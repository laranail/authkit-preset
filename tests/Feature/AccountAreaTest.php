<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Workbench\App\Models\VerifiedUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Notification;
use Simtabi\Laranail\AuthKit\Preset\Features;
use Simtabi\Laranail\AuthKit\Events\UsernameChanged;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\AuthKit\Contracts\EmailChangeInterface;
use Simtabi\Laranail\AuthKit\Notifications\VerifyEmailChange;

trait AccountAreaEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', VerifiedUser::class);
        $app['config']->set('laranail.authkit.user_model', VerifiedUser::class);
        $app['config']->set('laranail.authkit.login.identifiers', ['email', 'username']);
        $app['config']->set('laranail.authkit-preset.features', [
            ...$app['config']->get('laranail.authkit-preset.features'),
            Features::accountLifecycle(),
            Features::twoFactorAuthentication(),
        ]);

        AuthPreset::account()->path('account')->domain(null)->register();
    }
}

uses(AccountAreaEnvironment::class);

beforeEach(function (): void {
    Schema::table('users', fn (Blueprint $table) => $table->string('username')->nullable()->unique());

    $this->user = VerifiedUser::forceCreate([
        'name'              => 'Ada',
        'email'             => 'ada@example.com',
        'password'          => TestCredentials::password(),
        'email_verified_at' => now(),
    ]);
    $this->confirmed = ['auth.password_confirmed_at' => time()];
});

it('serves every page under one navigation, never stored by the browser', function (string $page): void {
    $response = $this->actingAs($this->user)->withSession($this->confirmed)->get('/account/' . $page);

    $response->assertOk()->assertSee('aria-label="Account sections"', false);

    foreach (['profile', 'email', 'password', 'security', 'data'] as $section) {
        $response->assertSee('href="' . url('/account/' . $section) . '"', false);
    }

    expect($response->headers->get('Cache-Control'))->toContain('no-store');
})->with(['profile', 'username', 'email', 'password', 'security', 'security/two-factor', 'security/passkeys', 'security/sessions', 'data']);

it('opens the front page on the profile', function (): void {
    $this->actingAs($this->user)->get('/account')->assertRedirect(url('/account/profile'));
});

it('puts every route behind the whole account stack', function (): void {
    $routes = array_filter(
        app('router')->getRoutes()->getRoutes(),
        static fn (Route $route): bool => str_starts_with((string) $route->getName(), 'laranail-auth.account-area.'),
    );

    expect(count($routes))->toBeGreaterThanOrEqual(15);

    foreach ($routes as $route) {
        $middleware = implode(' ', $route->gatherMiddleware());

        expect($middleware)->toContain('auth:web')
            ->toContain('RequireUnlockedSession')
            ->toContain('RequireTwoFactorEnrolment')
            ->toContain('verified:laranail-auth.verification.notice')
            ->toContain('PreventAuthenticatedPageCaching');

        if (! in_array('GET', $route->methods(), true)) {
            expect($middleware)->toContain('throttle:');
        }
    }
});

it('sends a guest to sign in and an unverified account to verify', function (): void {
    $this->get('/account/profile')->assertRedirect(route('login'));

    $this->user->forceFill(['email_verified_at' => null])->save();

    $this->actingAs($this->user)->get('/account/profile')->assertRedirect(route('verification.notice'));
});

it('asks for the password again before the sensitive pages', function (string $method, string $page): void {
    $this->actingAs($this->user)->call($method, '/account/' . $page)->assertRedirect(route('password.confirm'));
})->with([
    ['GET', 'username'], ['PUT', 'username'], ['GET', 'email'], ['PUT', 'email'], ['POST', 'email/resend'],
    ['DELETE', 'email/pending'], ['GET', 'data'], ['GET', 'security/two-factor'], ['GET', 'security/sessions'],
]);

it('saves the name and leaves the address alone', function (): void {
    $this->actingAs($this->user)->put('/account/profile', ['name' => 'Ada Lovelace', 'email' => 'mallory@example.com'])
        ->assertRedirect(url('/account/profile'))->assertSessionHasNoErrors();

    expect($this->user->fresh()->name)->toBe('Ada Lovelace')
        ->and($this->user->fresh()->email)->toBe('ada@example.com');
});

it('changes a username once the password is confirmed', function (): void {
    Event::fake([UsernameChanged::class]);

    $this->actingAs($this->user)->withSession($this->confirmed)->put('/account/username', ['username' => ' Ada '])
        ->assertRedirect(url('/account/username'))->assertSessionHasNoErrors();

    expect($this->user->fresh()->getAttribute('username'))->toBe('ada');
    Event::assertDispatched(UsernameChanged::class);
});

it('refuses a username another account holds', function (): void {
    VerifiedUser::forceCreate(['name' => 'Bo', 'email' => 'bo@example.com', 'username' => 'bo', 'password' => TestCredentials::password()]);

    $this->actingAs($this->user)->withSession($this->confirmed)->from('/account/username')->put('/account/username', ['username' => 'BO'])
        ->assertRedirect('/account/username')->assertSessionHasErrorsIn('updateProfileInformation', ['username']);
});

it('keeps the old address until the new one is proved, and returns to the account area', function (): void {
    Notification::fake();
    $this->actingAs($this->user)->withSession($this->confirmed);

    $this->put('/account/email', ['email' => 'New@Example.com'])
        ->assertRedirect(url('/account/email'))->assertSessionHasNoErrors();

    expect($this->user->fresh()->email)->toBe('ada@example.com')
        ->and(app(EmailChangeInterface::class)->pending($this->user)['email'] ?? null)->toBe('new@example.com');
    Notification::assertSentOnDemand(VerifyEmailChange::class);
    $this->get('/account/email')->assertSee('new@example.com');

    $this->post('/account/email/resend')->assertRedirect(url('/account/email'));
    $this->delete('/account/email/pending')->assertRedirect(url('/account/email'));

    expect(app(EmailChangeInterface::class)->pending($this->user))->toBeNull();
});

it('asks for the current password before changing it', function (): void {
    $new = TestCredentials::password('replacement');

    $this->actingAs($this->user)->from('/account/password')
        ->put('/auth/user/password', ['password' => $new, 'password_confirmation' => $new])
        ->assertSessionHasErrorsIn('updatePassword', ['current_password']);

    $this->actingAs($this->user)->from('/account/password')
        ->put('/auth/user/password', ['current_password' => TestCredentials::password(), 'password' => $new, 'password_confirmation' => $new])
        ->assertRedirect('/account/password')->assertSessionHasNoErrors();

    expect(Hash::check($new, $this->user->fresh()->password))->toBeTrue();
});

it('keeps the older user pages working', function (): void {
    $this->actingAs($this->user)->withSession($this->confirmed);

    foreach (['profile-information', 'password', 'two-factor', 'passkeys', 'sessions', 'account'] as $page) {
        $this->get('/auth/user/' . $page)->assertOk()->assertDontSee('aria-label="Account sections"', false);
    }
});
