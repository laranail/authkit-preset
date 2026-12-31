<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Auth\Notifications\ResetPassword;

trait PrimaryMountDomainEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('laranail.authkit-preset.domain', 'Auth.Example.Test');
        $app['config']->set('laranail.authkit-preset.prefix.web', '');
    }
}

uses(PrimaryMountDomainEnvironment::class);

it('serves the primary mount at the root of its subdomain only', function (): void {
    expect(route('login'))->toBe('http://auth.example.test/login');

    $this->get('http://auth.example.test/login')->assertOk();
    $this->get('http://AUTH.example.test/login')->assertOk();
    $this->get('http://localhost/login')->assertNotFound();
    $this->get('http://localhost/auth/login')->assertNotFound();
});

it('sends a signed-out visitor of the dashboard to the subdomain sign-in', function (): void {
    $this->get('http://auth.example.test/dashboard')->assertRedirect('http://auth.example.test/login');
});

it('mails a reset link on the configured host whatever host asked', function (): void {
    Notification::fake();
    $user = User::factory()->create();

    // Sent outside any mounted request, as a console command or the API would.
    $user->sendPasswordResetNotification('token-value');

    Notification::assertSentTo($user, ResetPassword::class, fn (ResetPassword $mail): bool => str_starts_with(
        $mail->toMail($user)->actionUrl,
        'http://auth.example.test/reset-password/',
    ));
});
