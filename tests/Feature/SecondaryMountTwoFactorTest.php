<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Auth\SessionGuard;
use PragmaRX\Google2FA\Google2FA;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\AuthKit\Services\TwoFactorAuthentication;

/**
 * The two-factor pages on a second guard's mount send their user back to that mount.
 *
 * `begin()`, `disable()` and the login's challenge redirect named the primary mount's route, so an
 * administrator who signed in or turned two-factor off on `admin/auth` landed on the `web` guard's
 * page, which is not theirs.
 */
trait SecondaryMountTwoFactorEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
        $app['config']->set('laranail.authkit-preset.guards', [
            'admin' => ['prefix' => 'admin/auth', 'name' => 'admin.'],
        ]);
        $app['config']->set('laranail.authkit.two_factor.enabled', true);
        $app['config']->set('laranail.authkit-preset.features', [
            ...$app['config']->get('laranail.authkit-preset.features'),
            'two-factor-authentication',
        ]);
    }
}

uses(SecondaryMountTwoFactorEnvironment::class);

beforeEach(function (): void {
    ensureTwoFactorMethodColumn();

    $this->admin = User::factory()->create(['password' => bcrypt(TestCredentials::password())]);
    $twoFactor = app(TwoFactorAuthentication::class);
    $this->secret = $twoFactor->begin($this->admin)['secret'];
    (void) $twoFactor->confirm($this->admin, (new Google2FA)->getCurrentOtp($this->secret));
});

/** Signed in on the admin guard only, with the password freshly confirmed. */
function asAdminWithConfirmedPassword(object $test, User $admin): object
{
    return $test->withSession([
        'login_admin_' . sha1(SessionGuard::class) => $admin->getAuthIdentifier(),
        'auth.password_confirmed_at'               => $at = time(),
        // Stamped, as the admin mount's own confirmation page leaves it.
        'laranail-authkit-preset.password_confirmation' => ['guard' => 'admin', 'id' => (string) $admin->getKey(), 'at' => $at],
    ]);
}

it('sends an enrolled administrator back to the admin two-factor page', function (): void {
    asAdminWithConfirmedPassword($this, $this->admin)
        ->post(route('laranail-auth.admin.user-two-factor.begin'))
        ->assertRedirect(route('laranail-auth.admin.user-two-factor.index'));
});

it('sends an administrator who turned two-factor off back to the admin page', function (): void {
    $codes = app(TwoFactorAuthentication::class)->recoveryCodes($this->admin->fresh());

    asAdminWithConfirmedPassword($this, $this->admin)
        ->post(route('laranail-auth.admin.user-two-factor.disable'), ['code' => $codes[0]])
        ->assertRedirect(route('laranail-auth.admin.user-two-factor.index'));
});

it('sends an administrator who signs in to the admin challenge page', function (): void {
    $this->post(route('laranail-auth.admin.login.store'), [
        'email'    => $this->admin->email,
        'password' => TestCredentials::password(),
    ])->assertRedirect(route('laranail-auth.admin.two-factor.challenge'));
});

it('points a JSON caller at the admin challenge page', function (): void {
    $this->postJson(route('laranail-auth.admin.login.store'), [
        'email'    => $this->admin->email,
        'password' => TestCredentials::password(),
    ])->assertStatus(202)
        ->assertJsonPath('data.challenge_url', route('laranail-auth.admin.two-factor.challenge'));
});
