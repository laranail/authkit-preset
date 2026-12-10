<?php

declare(strict_types=1);

uses(Tests\Concerns\UsesPublishedPresetViews::class);
beforeEach(fn () => $this->publishPresetViews());
afterEach(fn () => $this->removePublishedPresetViews());

use Workbench\App\Models\User;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

// The registration page says what the password must be, asks only for what AuthKit requires, and
// shows the product's own name, logo and colour without letting a setting write markup.

trait RegistrationPageEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laranail.authkit.passwords.check_breached', false);
    }
}

uses(RegistrationPageEnvironment::class);

it('shows the password rules AuthKit validates against, and follows their settings', function (): void {
    $this->get(route('register'))->assertOk()
        ->assertSee('At least 15 characters.')
        ->assertSee('aria-describedby="password-hint"', false)
        ->assertDontSee('Not a password exposed in a known data breach.');

    config(['laranail.authkit.passwords.min_length' => 20, 'laranail.authkit.passwords.check_breached' => true]);

    $this->get(route('register'))->assertSee('At least 20 characters.')->assertSee('Not a password exposed in a known data breach.');
});

it('asks for the password twice, and a name, as before', function (): void {
    $this->get(route('register'))
        ->assertSee('name="password_confirmation"', false)
        ->assertSee('Full name')
        ->assertDontSee('Full name (optional)');
});

it('asks only for what AuthKit requires', function (): void {
    config(['laranail.authkit.registration.require_name' => false, 'laranail.authkit.registration.confirm_password' => false]);

    $this->get(route('register'))
        ->assertDontSee('name="password_confirmation"', false)
        ->assertSee('Full name (optional)');

    $this->post(route('register.store'), ['email' => 'akosua@example.com', 'password' => TestCredentials::password()])
        ->assertSessionHasNoErrors()->assertRedirect();

    expect(User::query()->where('email', 'akosua@example.com')->exists())->toBeTrue();
});

it('shows the product\'s own name, logo, favicon and colour', function (): void {
    config(['laranail.authkit-preset.branding' => [
        'name'          => 'Kente Books', 'logo_url' => 'https://cdn.example.com/kente.svg', 'favicon_url' => '/favicon-kente.png',
        'primary_color' => '#0f766e', 'hover_color' => '#14b8a6',
    ]]);

    $this->get(route('login'))->assertOk()
        ->assertSee('<title>Kente Books - ', false)
        ->assertSee('<img src="https://cdn.example.com/kente.svg" alt="Kente Books"', false)
        ->assertSee('<link rel="icon" href="/favicon-kente.png">', false)
        ->assertSee('--color-indigo-600: #0f766e; --color-indigo-500: #14b8a6;', false);
});

it('drops a branding value that could carry markup or script', function (): void {
    config(['laranail.authkit-preset.branding' => [
        'name'          => '<script>alert(1)</script>',
        'logo_url'      => 'javascript:alert(1)',
        'favicon_url'   => '//evil.example/icon.png',
        'primary_color' => 'red;}</style><script>alert(1)</script>',
    ]]);

    $page = $this->get(route('login'))->assertOk()->getContent();

    expect($page)->not->toContain('<script>alert(1)</script>')
        ->and($page)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and($page)->not->toContain('javascript:alert')
        ->and($page)->not->toContain('evil.example')
        ->and($page)->not->toContain('--color-indigo-600');
});
