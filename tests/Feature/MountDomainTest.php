<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Workbench\App\Models\Admin;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Auth\Notifications\ResetPassword;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

trait MountDomainEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.admins', ['driver' => 'eloquent', 'model' => Admin::class]);
        $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'admins']);
        $app['config']->set('auth.passwords.admins', [
            'provider' => 'admins', 'table' => 'admin_password_reset_tokens', 'expire' => 60, 'throttle' => 0,
        ]);
        $app['config']->set('laranail.authkit-preset.guards', [
            'admin' => ['domain' => 'admin.example.test', 'prefix' => '', 'name' => 'admin.'],
        ]);
    }
}

uses(MountDomainEnvironment::class);

function domainAdmin(string $email = 'staff@example.test', ?string $password = null): Admin
{
    return Admin::forceCreate([
        'name'     => 'Staff',
        'email'    => $email,
        'password' => bcrypt($password ?? TestCredentials::password()),
    ]);
}

function adminSession(object $test, Admin $admin): object
{
    return $test->withSession(['login_admin_' . sha1(SessionGuard::class) => $admin->getAuthIdentifier()]);
}

it('serves a mount on its own subdomain, and the primary mount on its path', function (): void {
    expect(route('laranail-auth.admin.login'))->toBe('http://admin.example.test/login')
        ->and(route('login'))->toBe('http://localhost/auth/login');

    $this->get('http://admin.example.test/login')->assertOk()->assertSee('http://admin.example.test/login');
    $this->get('http://localhost/auth/login')->assertOk();
});

it('does not answer another population\'s pages on a claimed host', function (): void {
    $this->get('http://admin.example.test/auth/register')->assertNotFound();
    $this->get('http://admin.example.test/auth/login')->assertNotFound();
    $this->get('http://localhost/auth/register')->assertOk();
});

it('sends a signed-out visitor to the mount\'s own sign-in page', function (): void {
    $this->get('http://admin.example.test/user/password')->assertRedirect('http://admin.example.test/login');
});

it('sends a signed-in visitor of a guest page to the mount\'s own dashboard', function (): void {
    adminSession($this, domainAdmin())
        ->get('http://admin.example.test/login')
        ->assertRedirect('http://admin.example.test/dashboard');
});

it('lands a sign-in on the mount\'s own dashboard', function (): void {
    domainAdmin(password: $password = TestCredentials::password());

    $this->post('http://admin.example.test/login', ['email' => 'staff@example.test', 'password' => $password])
        ->assertRedirect('http://admin.example.test/dashboard');

    $this->assertAuthenticated('admin');
    $this->assertGuest('web');
    $this->get('http://admin.example.test/dashboard')->assertOk();
});

it('resets the mount\'s own population, by a link on the mount\'s host', function (): void {
    Notification::fake();
    $admin = domainAdmin('same@example.test');
    $customer = User::factory()->create(['email' => 'same@example.test']);

    $this->post('http://admin.example.test/forgot-password', ['email' => 'same@example.test']);

    Notification::assertNotSentTo($customer, ResetPassword::class);
    Notification::assertSentTo($admin, ResetPassword::class, function (ResetPassword $mail) use ($admin): bool {
        return str_starts_with($mail->toMail($admin)->actionUrl, 'http://admin.example.test/reset-password/');
    });
});

it('refuses two mounts that claim the same host and prefix', function (): void {
    config()->set('laranail.authkit-preset.guards', [
        'admin' => ['domain' => 'admin.example.test', 'prefix' => 'auth'],
        'staff' => ['domain' => 'ADMIN.example.test', 'prefix' => '/auth/'],
    ]);

    AuthPreset::assertDistinctMounts();
})->throws(InvalidArgumentException::class);

it('refuses a domain that is not a bare host name', function (string $domain): void {
    config()->set('laranail.authkit-preset.guards', ['admin' => ['domain' => $domain]]);

    AuthPreset::mounts();
})->with(['https://admin.example.test', 'admin.example.test/auth', '{tenant}.example.test'])
    ->throws(InvalidArgumentException::class);

it('accepts passkey ceremonies from each mount domain', function (): void {
    expect(config('passkeys.allowed_origins'))->toContain('http://admin.example.test');
});

it('completes a reset on the mount and changes only that population', function (): void {
    Notification::fake();
    $admin = domainAdmin('same@example.test');
    $customer = User::factory()->create(['email' => 'same@example.test']);
    $customerHash = $customer->password;
    $token = null;

    $this->post('http://admin.example.test/forgot-password', ['email' => 'same@example.test']);
    Notification::assertSentTo($admin, ResetPassword::class, function (ResetPassword $mail) use (&$token): bool {
        $token = $mail->token;

        return true;
    });

    $password = TestCredentials::password('replacement');
    $this->post('http://admin.example.test/reset-password', [
        'token'                 => $token,
        'email'                 => 'same@example.test',
        'password'              => $password,
        'password_confirmation' => $password,
    ])->assertRedirect('http://admin.example.test/login');

    expect(Hash::check($password, $admin->refresh()->password))->toBeTrue()
        ->and($customer->refresh()->password)->toBe($customerHash);
});

it('counts the primary mount\'s domain and keeps each population\'s broker', function (): void {
    config()->set('laranail.authkit-preset.domain', 'auth.example.test');

    expect(AuthPreset::mountDomains())->toContain('auth.example.test')
        ->and(AuthPreset::passwordBroker('admin'))->toBe('admins');
});

it('links a verification mail to the mount it was asked for on', function (): void {
    Notification::fake();
    $admin = domainAdmin();

    adminSession($this, $admin)->post('http://admin.example.test/email/verification-notification');

    Notification::assertSentTo($admin, VerifyEmail::class, fn (VerifyEmail $mail): bool => str_starts_with(
        $mail->toMail($admin)->actionUrl,
        'http://admin.example.test/email/verify/',
    ));
});

it('offers no password reset to a population that has no broker', function (): void {
    config()->set('auth.passwords.admins', null);

    expect(AuthPreset::passwordBroker('admin'))->toBeNull();
});

it('never falls back to the default broker for a population that has none', function (): void {
    Notification::fake();
    $customer = User::factory()->create(['email' => 'same@example.test']);
    config()->set('auth.passwords.admins', null);

    // The routes were registered while the broker existed, as a route cache would keep them.
    $this->post('http://admin.example.test/forgot-password', ['email' => 'same@example.test'])->assertNotFound();

    Notification::assertNotSentTo($customer, ResetPassword::class);
});

it('renders a sign-in page for a population with no broker', function (): void {
    config()->set('auth.passwords.admins', null);

    $this->get('http://admin.example.test/login')->assertOk()->assertDontSee('forgot-password');
});

it('refuses a broker that belongs to another population', function (): void {
    config()->set('laranail.authkit-preset.guards.admin.passwords', 'users');

    AuthPreset::passwordBroker('admin');
})->throws(InvalidArgumentException::class);

it('links a mail sent outside any request by whom it is addressed to', function (): void {
    Notification::fake();
    $admin = domainAdmin();

    $admin->sendPasswordResetNotification('token-value');

    Notification::assertSentTo($admin, ResetPassword::class, fn (ResetPassword $mail): bool => str_starts_with(
        $mail->toMail($admin)->actionUrl,
        'http://admin.example.test/reset-password/',
    ));
});

it('refuses a mount that claims the main host away from the primary one', function (): void {
    config()->set('laranail.authkit-preset.guards', ['admin' => ['domain' => 'localhost', 'prefix' => 'admin']]);

    AuthPreset::assertDistinctMounts();
})->throws(InvalidArgumentException::class);

it('offers no password reset to a population sharing another one token table', function (): void {
    // Tokens are keyed by email alone, so one would stand for both accounts with that address.
    config()->set('auth.passwords.admins.table', 'password_reset_tokens');
    Notification::fake();
    $admin = domainAdmin('same@example.test');

    expect(AuthPreset::passwordBroker('admin'))->toBeNull()
        ->and(AuthPreset::offersPasswordReset('admin'))->toBeFalse()
        ->and(AuthPreset::offersPasswordReset('web'))->toBeTrue();

    $this->post('http://admin.example.test/forgot-password', ['email' => 'same@example.test'])->assertNotFound();

    Notification::assertNotSentTo($admin, ResetPassword::class);
});

it('does not answer the primary guard\'s REST API on an additional mount\'s host', function (): void {
    $url = route('laranail-auth-api.login', absolute: false);

    $this->postJson('http://admin.example.test' . $url)->assertNotFound();
    $this->postJson('http://localhost' . $url)->assertUnprocessable();
});
