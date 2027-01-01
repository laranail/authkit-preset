<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Workbench\App\Models\Admin;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

/** A mount has its own captcha, limits, branding and pages; the others keep the application's. */
trait MountSettingsEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('laranail.authkit-preset.throttles.login', ['max_attempts' => 5, 'per_ip_max_attempts' => 5, 'decay_minutes' => 1]);

        AuthPreset::addGuard('admin')->model(Admin::class)->prefix('admin/auth')
            ->captcha()
            ->throttle('login', maxAttempts: 2, perIpMaxAttempts: 2)
            ->branding(name: 'Back office')
            ->registration()
            ->template('forgot-password', 'back-office-forgot')
            ->design('back-office-design')
            ->register();
    }
}

uses(MountSettingsEnvironment::class);

beforeEach(function (): void {
    $this->app['view']->getFinder()->addLocation($this->views = sys_get_temp_dir() . '/mount-views-' . getmypid());
    @mkdir($this->views);
    @mkdir($this->views . '/design');
    $this->app['view']->addNamespace('back-office-design', $this->views . '/design');
    file_put_contents($this->views . '/design/login.blade.php', 'designed sign-in');
    file_put_contents($this->views . '/back-office-forgot.blade.php', 'back office recovery');
});

it('limits sign-in by the mount figures, apart from the primary mount', function (): void {
    foreach (range(1, 2) as $attempt) {
        $this->post(route('laranail-auth.admin.login.store'), [])->assertStatus(302);
    }

    $this->post(route('laranail-auth.admin.login.store'), [])->assertTooManyRequests();

    foreach (range(1, 5) as $attempt) {
        $this->post(route('laranail-auth.login.store'), [])->assertStatus(302);
    }

    $this->post(route('laranail-auth.login.store'), [])->assertTooManyRequests();
});

it('asks for a captcha on that mount only', function (): void {
    $this->get(route('laranail-auth.admin.login'))->assertOk();
    expect(AuthPreset::captchaEnabled())->toBeTrue();

    $this->get(route('laranail-auth.login'))->assertOk();
    expect(AuthPreset::captchaEnabled())->toBeFalse();
});

it('brands and renders that mount pages its own way', function (): void {
    $this->get(route('laranail-auth.admin.register'))->assertSee('Back office');
    $this->get(route('laranail-auth.login'))->assertDontSee('Back office');
    $this->get(route('laranail-auth.admin.password.request'))->assertSee('back office recovery');
    $this->get(route('laranail-auth.password.request'))->assertDontSee('back office recovery');
});

it('refuses a limiter or a page that does not exist', function (Closure $mistake): void {
    expect(fn () => $mistake(AuthPreset::addGuard('partner')))->toThrow(InvalidArgumentException::class);
})->with([
    'limiter' => [fn ($guard) => $guard->throttle('nothing', 1, 1)],
    'page'    => [fn ($guard) => $guard->template('nothing', 'view')],
]);

it('takes a mount pages from its design and keeps the rest', function (): void {
    $this->get(route('laranail-auth.admin.login'))->assertSee('designed sign-in');
    $this->get(route('laranail-auth.login'))->assertDontSee('designed sign-in');

    // A page named outright beats the design; a page the design lacks is the package's own.
    $this->get(route('laranail-auth.admin.password.request'))->assertSee('back office recovery');
    $this->get(route('laranail-auth.admin.register'))->assertOk()->assertSee('Back office');
});

it('refuses a design nobody registered', function (): void {
    config()->set('laranail.authkit-preset.design', 'no-such-design');

    $this->withoutExceptionHandling()->get(route('laranail-auth.login'));
})->throws(LogicException::class, 'No view namespace [no-such-design]');
