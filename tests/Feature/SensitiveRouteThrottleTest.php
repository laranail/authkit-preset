<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Cache\RateLimiter;
use PragmaRX\Google2FA\Google2FA;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\AuthKit\Services\TwoFactorAuthentication;
use Simtabi\Laranail\AuthKit\Contracts\AccountLockoutInterface;

trait SensitiveRouteThrottleEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laranail.authkit.two_factor.enabled', true);
        $app['config']->set('laranail.authkit-preset.features', [
            ...$app['config']->get('laranail.authkit-preset.features'),
            'two-factor-authentication',
        ]);
    }
}

uses(SensitiveRouteThrottleEnvironment::class);

beforeEach(function (): void {
    ensureTwoFactorMethodColumn();
    cache()->flush();

    $this->password = TestCredentials::password('current');
    $this->user = User::factory()->create(['password' => Hash::make($this->password)]);
});

/** @return array{0: string, 1: list<string>} */
function enrollSensitiveRouteTwoFactor(User $user): array
{
    $twoFactor = app(TwoFactorAuthentication::class);
    $secret = $twoFactor->begin($user)['secret'];
    $codes = $twoFactor->confirm($user, (new Google2FA)->getCurrentOtp($secret));
    cache()->flush();

    return [$secret, array_values($codes ?? [])];
}

function wrongSensitiveRouteTotp(string $secret): string
{
    return (new Google2FA)->getCurrentOtp($secret) === '000000' ? '111111' : '000000';
}

it('uses named vendor-scoped limiters with independent counters on sensitive routes', function (): void {
    $expected = [
        'user-password.update'           => 'laranail-authkit-preset-password-update',
        'password.confirm.store'         => 'laranail-authkit-preset-password-confirmation',
        'two-factor.challenge.verify'    => 'laranail-authkit-preset-two-factor-challenge',
        'user-two-factor.begin'          => 'laranail-authkit-preset-two-factor-begin',
        'user-two-factor.confirm'        => 'laranail-authkit-preset-two-factor-confirm',
        'user-two-factor.disable'        => 'laranail-authkit-preset-two-factor-disable',
        'user-two-factor.recovery-codes' => 'laranail-authkit-preset-two-factor-recovery-codes',
    ];

    foreach ($expected as $name => $limiterName) {
        $route = Route::getRoutes()->getByName(AuthPreset::routeName($name));

        expect($route)->not->toBeNull("route {$name} was not registered");

        $throttles = collect($route->gatherMiddleware())
            ->filter(fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'throttle:'))
            ->values()
            ->all();

        expect($throttles)->toBe(['throttle:' . $limiterName])
            ->and(app(RateLimiter::class)->limiter($limiterName))->not->toBeNull();
    }
});

it('throttles repeated failed password confirmations and accepts a valid one afterwards', function (): void {
    $wrong = TestCredentials::password('wrong');

    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->user)->from(route('password.confirm'))
            ->post(route('password.confirm.store'), ['password' => $wrong])
            ->assertRedirect(route('password.confirm'))
            ->assertSessionHasErrors('password');
    }

    $this->actingAs($this->user)->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['password' => $wrong])
        ->assertStatus(429);

    cache()->flush();

    $this->actingAs($this->user)->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['password' => $this->password])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('auth.password_confirmed_at');
});

it('throttles repeated failed password updates and accepts a valid one afterwards', function (): void {
    $wrong = TestCredentials::password('wrong');
    $new = TestCredentials::password('new');

    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->user)->from(route('user-password.edit'))
            ->put(route('user-password.update'), [
                'current_password'      => $wrong,
                'password'              => $new,
                'password_confirmation' => $new,
            ])
            ->assertRedirect(route('user-password.edit'))
            ->assertSessionHasErrorsIn(errorBag: 'updatePassword', keys: ['current_password']);
    }

    $this->actingAs($this->user)->from(route('user-password.edit'))
        ->put(route('user-password.update'), [
            'current_password'      => $wrong,
            'password'              => $new,
            'password_confirmation' => $new,
        ])
        ->assertStatus(429);

    cache()->flush();

    $this->actingAs($this->user)->from(route('user-password.edit'))
        ->put(route('user-password.update'), [
            'current_password'      => $this->password,
            'password'              => $new,
            'password_confirmation' => $new,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Hash::check($new, $this->user->fresh()->password))->toBeTrue();
});

it('keeps per-user budgets separate for different accounts on the same address', function (): void {
    $wrong = TestCredentials::password('wrong');

    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->user)->from(route('password.confirm'))
            ->post(route('password.confirm.store'), ['password' => $wrong])
            ->assertSessionHasErrors('password');
    }

    $other = User::factory()->create(['password' => Hash::make(TestCredentials::password('other'))]);

    $this->flushSession();
    $this->app['auth']->forgetGuards();

    $this->actingAs($other)->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['password' => $wrong])
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHasErrors('password');
});

it('enforces the per-IP budget across accounts', function (): void {
    config()->set('laranail.authkit-preset.throttles.password_confirmation', [
        'max_attempts'        => 5,
        'per_ip_max_attempts' => 2,
        'decay_minutes'       => 1,
    ]);

    $wrong = TestCredentials::password('wrong');

    for ($i = 0; $i < 2; $i++) {
        $this->actingAs($this->user)->from(route('password.confirm'))
            ->post(route('password.confirm.store'), ['password' => $wrong])
            ->assertSessionHasErrors('password');
    }

    $other = User::factory()->create(['password' => Hash::make(TestCredentials::password('other'))]);

    $this->flushSession();
    $this->app['auth']->forgetGuards();

    $this->actingAs($other)->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['password' => $wrong])
        ->assertStatus(429);
});

it('keeps endpoint budgets independent for the same account', function (): void {
    $wrong = TestCredentials::password('wrong');

    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->user)->from(route('password.confirm'))
            ->post(route('password.confirm.store'), ['password' => $wrong])
            ->assertSessionHasErrors('password');
    }

    $this->actingAs($this->user)->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['password' => $wrong])
        ->assertStatus(429);

    $new = TestCredentials::password('new');

    $this->actingAs($this->user)->from(route('user-password.edit'))
        ->put(route('user-password.update'), [
            'current_password'      => $wrong,
            'password'              => $new,
            'password_confirmation' => $new,
        ])
        ->assertRedirect(route('user-password.edit'))
        ->assertSessionHasErrorsIn(errorBag: 'updatePassword', keys: ['current_password']);
});

it('counts failed password confirmation and password update toward account lockout', function (): void {
    config(['laranail.authkit.lockout.max_attempts' => 2]);
    $lockout = app(AccountLockoutInterface::class);

    $wrong = TestCredentials::password('wrong');

    $this->actingAs($this->user)->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['password' => $wrong])
        ->assertSessionHasErrors('password');
    expect($lockout->retryAfter($this->user, 'web'))->toBe(0);

    $this->actingAs($this->user)->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['password' => $wrong])
        ->assertStatus(429);
    expect($lockout->retryAfter($this->user, 'web'))->toBeGreaterThan(0);

    $other = User::factory()->create(['password' => Hash::make(TestCredentials::password('other'))]);
    $new = TestCredentials::password('new');

    $this->flushSession();
    $this->app['auth']->forgetGuards();

    $this->actingAs($other)->from(route('user-password.edit'))
        ->put(route('user-password.update'), [
            'current_password'      => $wrong,
            'password'              => $new,
            'password_confirmation' => $new,
        ])
        ->assertSessionHasErrorsIn(errorBag: 'updatePassword', keys: ['current_password']);
    expect($lockout->retryAfter($other, 'web'))->toBe(0);

    $this->actingAs($other)->from(route('user-password.edit'))
        ->put(route('user-password.update'), [
            'current_password'      => $wrong,
            'password'              => $new,
            'password_confirmation' => $new,
        ])
        ->assertStatus(429);
    expect($lockout->retryAfter($other, 'web'))->toBeGreaterThan(0);
});

it('does not count an empty current password toward account lockout', function (): void {
    config(['laranail.authkit.lockout.max_attempts' => 1]);
    $new = TestCredentials::password('new');

    $this->actingAs($this->user)->from(route('user-password.edit'))
        ->put(route('user-password.update'), [
            'current_password'      => '',
            'password'              => $new,
            'password_confirmation' => $new,
        ])
        ->assertRedirect(route('user-password.edit'))
        ->assertSessionHasErrorsIn(errorBag: 'updatePassword', keys: ['current_password']);

    expect(app(AccountLockoutInterface::class)->retryAfter($this->user, 'web'))->toBe(0);
});

it('counts one refused two-factor code once toward account lockout', function (): void {
    config(['laranail.authkit.lockout.max_attempts' => 2]);
    enrollSensitiveRouteTwoFactor($this->user);
    $invalid = 'AAAAAAAAAA-BBBBBBBBBB';

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->from(route('user-two-factor.index'))
        ->post(route('user-two-factor.disable'), ['code' => $invalid])
        ->assertRedirect(route('user-two-factor.index'))
        ->assertSessionHasErrors('code');

    expect(app(AccountLockoutInterface::class)->retryAfter($this->user, 'web'))->toBe(0);

    $this->from(route('user-two-factor.index'))
        ->post(route('user-two-factor.disable'), ['code' => $invalid])
        ->assertTooManyRequests();
});

it('throttles repeated failed two-factor confirmations and accepts a valid code afterwards', function (): void {
    $twoFactor = app(TwoFactorAuthentication::class);
    $secret = $twoFactor->begin($this->user)['secret'];
    $wrong = wrongSensitiveRouteTotp($secret);

    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('user-two-factor.index'))
            ->post(route('user-two-factor.confirm'), ['code' => $wrong])
            ->assertRedirect(route('user-two-factor.index'))
            ->assertSessionHasErrors('code');
    }

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->from(route('user-two-factor.index'))
        ->post(route('user-two-factor.confirm'), ['code' => $wrong])
        ->assertStatus(429);

    cache()->flush();

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('user-two-factor.confirm'), ['code' => (new Google2FA)->getCurrentOtp($secret)])
        ->assertOk()
        ->assertSee('Save your recovery codes');
});

it('throttles repeated failed recovery-code regeneration and keeps it independent from disabling', function (): void {
    [, $codes] = enrollSensitiveRouteTwoFactor($this->user);
    $invalid = 'invalidcode-invalidco';

    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('user-two-factor.index'))
            ->post(route('user-two-factor.recovery-codes'), ['code' => $invalid])
            ->assertRedirect(route('user-two-factor.index'))
            ->assertSessionHasErrors('code');
    }

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->from(route('user-two-factor.index'))
        ->post(route('user-two-factor.recovery-codes'), ['code' => $invalid])
        ->assertStatus(429);

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('user-two-factor.disable'), ['code' => $codes[0]])
        ->assertRedirect(route('user-two-factor.index'))
        ->assertSessionHasNoErrors();

    expect(app(TwoFactorAuthentication::class)->enabled($this->user->fresh()))->toBeFalse();
});

it('throttles repeated failed two-factor disables and accepts a valid code afterwards', function (): void {
    [, $codes] = enrollSensitiveRouteTwoFactor($this->user);
    $invalid = 'invalidcode-invalidco';

    for ($i = 0; $i < 5; $i++) {
        $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
            ->from(route('user-two-factor.index'))
            ->post(route('user-two-factor.disable'), ['code' => $invalid])
            ->assertRedirect(route('user-two-factor.index'))
            ->assertSessionHasErrors('code');
    }

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->from(route('user-two-factor.index'))
        ->post(route('user-two-factor.disable'), ['code' => $invalid])
        ->assertStatus(429);

    cache()->flush();

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('user-two-factor.disable'), ['code' => $codes[0]])
        ->assertRedirect(route('user-two-factor.index'))
        ->assertSessionHasNoErrors();

    expect(app(TwoFactorAuthentication::class)->enabled($this->user->fresh()))->toBeFalse();
});

it('throttles repeated two-factor enrolment starts', function (): void {
    config()->set('laranail.authkit-preset.throttles.two_factor_begin.max_attempts', 2);

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('user-two-factor.begin'))
        ->assertOk();
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('user-two-factor.begin'))
        ->assertOk();
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('user-two-factor.begin'))
        ->assertStatus(429);
});

it('counts failed two-factor recovery-code attempts toward account lockout', function (): void {
    config(['laranail.authkit.lockout.max_attempts' => 2]);
    enrollSensitiveRouteTwoFactor($this->user);
    $lockout = app(AccountLockoutInterface::class);
    $invalid = 'invalidcode-invalidco';

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->from(route('user-two-factor.index'))
        ->post(route('user-two-factor.recovery-codes'), ['code' => $invalid])
        ->assertSessionHasErrors('code');
    expect($lockout->retryAfter($this->user, 'web'))->toBe(0);

    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->from(route('user-two-factor.index'))
        ->post(route('user-two-factor.recovery-codes'), ['code' => $invalid])
        ->assertStatus(429);
    expect($lockout->retryAfter($this->user, 'web'))->toBeGreaterThan(0);
});

it('counts failed two-factor sign-in challenges toward account lockout', function (): void {
    config(['laranail.authkit.lockout.max_attempts' => 2]);
    enrollSensitiveRouteTwoFactor($this->user);
    $lockout = app(AccountLockoutInterface::class);
    $invalid = 'invalidcode-invalidco';

    $this->withSession(['authkit.two_factor_pending' => ['user_id' => $this->user->id, 'guard' => 'web']])
        ->post(route('two-factor.challenge.verify'), ['code' => $invalid])
        ->assertSessionHasErrors('code');
    expect($lockout->retryAfter($this->user, 'web'))->toBe(0);

    $this->withSession(['authkit.two_factor_pending' => ['user_id' => $this->user->id, 'guard' => 'web']])
        ->post(route('two-factor.challenge.verify'), ['code' => $invalid])
        ->assertStatus(429);
    expect($lockout->retryAfter($this->user, 'web'))->toBeGreaterThan(0);
});
