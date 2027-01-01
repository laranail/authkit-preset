<?php

declare(strict_types=1);

use Illuminate\Support\Facades\View;
use Simtabi\Laranail\AuthKit\Preset\Features;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Preset\Support\PresetSetup;

trait BuilderPresetEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        View::addNamespace('app-auth', __DIR__ . '/../fixtures/views');

        AuthKit::configure()->preset(static fn (PresetSetup $preset) => $preset
            ->features(Features::login(), Features::logout())
            ->prefix('account')
            ->branding(name: 'Acme', primaryColor: '#112233')
            ->template('login', 'app-auth::sign-in')
            ->redirects(afterLogin: '/home')
            ->codeInput(variant: 'segmented')
            ->rememberFor(60)
            ->throttle('password_update', maxAttempts: 3, perIpMaxAttempts: 6));
    }
}

uses(BuilderPresetEnvironment::class);

it('writes what the chain says into the preset config', function (): void {
    expect(config('laranail.authkit-preset.features'))->toBe([Features::login(), Features::logout()])
        ->and(config('laranail.authkit-preset.redirects.after_login'))->toBe('/home')
        ->and(config('laranail.authkit-preset.redirects.after_logout'))->toBe('/')
        ->and(config('laranail.authkit-preset.code_input.variant'))->toBe('segmented')
        ->and(config('laranail.authkit-preset.session.remember_minutes'))->toBe(60)
        ->and(config('laranail.authkit-preset.throttles.password_update'))->toBe(['max_attempts' => 3, 'per_ip_max_attempts' => 6, 'decay_minutes' => 1])
        ->and(AuthPreset::branding()['name'])->toBe('Acme');
});

it('serves the pages where the chain put them, from the template it named', function (): void {
    $this->get('account/login')->assertOk()->assertSee('Acme staff door');
    $this->get('auth/login')->assertNotFound();
    $this->get('account/register')->assertNotFound();
});

it('keeps the package page for every other template', function (): void {
    expect(AuthPreset::view('forgot-password'))->toBe('laranail/authkit-preset::blade.forgot-password')
        ->and(AuthPreset::view('login'))->toBe('app-auth::sign-in');
});

it('refuses a template for a page the preset does not have', function (): void {
    expect(fn () => (new PresetSetup(app('config')))->template('logni', 'app-auth::sign-in'))
        ->toThrow(InvalidArgumentException::class, 'logni');
});
