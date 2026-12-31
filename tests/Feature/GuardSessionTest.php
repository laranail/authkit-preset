<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Workbench\App\Models\Admin;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

/** Guards on one host keep separate sessions: a declared guard's pages use a cookie of its own. */
trait GuardSessionEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);

        AuthPreset::addGuard('admin')->model(Admin::class)->prefix('admin/auth')->dashboard('/admin')->register();
    }
}

uses(GuardSessionEnvironment::class);

it('gives the guard pages their own session cookie and leaves the rest alone', function (): void {
    $cookie = config('session.cookie');

    $this->get(route('laranail-auth.admin.login'))->assertOk()->assertCookie($cookie . '_admin')->assertCookieMissing($cookie);
    $this->get(route('laranail-auth.login'))->assertOk()->assertCookie($cookie)->assertCookieMissing($cookie . '_admin');
});

it('covers the paths of the mount and its dashboard', function (): void {
    expect(config('laranail.authkit-preset.guards.admin.session_paths'))->toBe(['admin/auth', 'admin']);
});
