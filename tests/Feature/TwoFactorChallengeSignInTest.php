<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use PragmaRX\Google2FA\Google2FA;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\AuthKit\Events\SessionAuthenticated;
use Simtabi\Laranail\AuthKit\Services\TwoFactorAuthentication;

// Finishing the challenge is a sign-in, so it goes through AuthKit's LoginUser like every other
// sign-in: a disabled account is refused there, and listeners hear SessionAuthenticated. The pending
// sign-in lives under AuthKit's own key, which authkit-social-login writes too.

trait TwoFactorChallengeSignInEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laranail.authkit.two_factor.enabled', true);
        $app['config']->set('laranail.authkit-preset.features', [...$app['config']->get('laranail.authkit-preset.features'), 'two-factor-authentication']);
    }
}

uses(TwoFactorChallengeSignInEnvironment::class);

beforeEach(function (): void {
    ensureTwoFactorMethodColumn();

    $this->user = User::factory()->create();
    $twoFactor = app(TwoFactorAuthentication::class);
    $this->secret = $twoFactor->begin($this->user)['secret'];
    (void) $twoFactor->confirm($this->user, (new Google2FA)->getCurrentOtp($this->secret));
    cache()->flush();
});

function pendingUnder(string $key, $test): void
{
    $test->withSession([$key => ['user_id' => $test->user->id, 'guard' => 'web']]);
}

it('reads the pending sign-in from AuthKit\'s key', function (): void {
    expect(AuthKit::TWO_FACTOR_PENDING)->toBe('authkit.two_factor_pending');

    pendingUnder(AuthKit::TWO_FACTOR_PENDING, $this);
    $this->get(route('two-factor.challenge'))->assertOk();
});

it('signs in through AuthKit, so listeners hear it', function (): void {
    Event::fake([SessionAuthenticated::class]);
    pendingUnder(AuthKit::TWO_FACTOR_PENDING, $this);

    $this->post(route('two-factor.challenge.verify'), ['code' => (new Google2FA)->getCurrentOtp($this->secret)])
        ->assertRedirect()->assertSessionMissing(AuthKit::TWO_FACTOR_PENDING);

    $this->assertAuthenticatedAs($this->user);
    Event::assertDispatched(SessionAuthenticated::class, fn (SessionAuthenticated $event): bool => $event->userId === (string) $this->user->getKey());
});

it('refuses a disabled account at the end of the challenge, and spends the pending sign-in', function (): void {
    Schema::table('users', fn (Blueprint $table) => $table->timestamp('disabled_at')->nullable());
    config(['laranail.authkit.accounts.disabled_attribute' => 'disabled_at']);
    $this->user->forceFill(['disabled_at' => now()])->save();
    pendingUnder(AuthKit::TWO_FACTOR_PENDING, $this);

    $this->post(route('two-factor.challenge.verify'), ['code' => (new Google2FA)->getCurrentOtp($this->secret)])
        ->assertForbidden();

    $this->assertGuest();
    expect(session(AuthKit::TWO_FACTOR_PENDING))->toBeNull();
});
