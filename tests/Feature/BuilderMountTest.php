<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Workbench\App\Models\Admin;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\AuthKit\Support\GuardSetup;
use Simtabi\Laranail\AuthKit\Preset\Support\GuardBuilder;

/** One `registersImplementation()` call defines a guard in AuthKit and mounts its pages here. */
trait BuilderMountEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);

        AuthKit::configure()->registersImplementation('admin', static fn (GuardSetup $admin) => $admin
            ->model(Admin::class)
            ->rememberFor(120)
            ->mount(static fn (GuardBuilder $mount) => $mount->prefix('admin/auth')->dashboard('/admin')));
    }
}

uses(BuilderMountEnvironment::class);

it('defines the guard and mounts its pages in one call', function (): void {
    expect(config('auth.guards.admin'))->toBe(['driver' => 'session', 'provider' => 'admins', 'remember' => 120])
        ->and(config('auth.passwords.admins.table'))->toBe('admin_password_reset_tokens')
        ->and(config('laranail.authkit-preset.guards.admin.passwords'))->toBe('admins')
        ->and(app('router')->getRoutes()->getByName('laranail-auth.admin.login')?->uri())->toBe('admin/auth/login');
});
