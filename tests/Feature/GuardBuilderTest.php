<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Workbench\App\Models\Admin;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

final class GuardBuilderStaff extends Illuminate\Foundation\Auth\User {}

/** Declaring a guard gives it its own provider, broker and reset table, as ordinary config. */
trait GuardBuilderEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);

        AuthPreset::addGuard('admin')
            ->model(Admin::class)
            ->prefix('admin/auth')
            ->dashboard('/admin')
            ->middleware(['cache.headers:no_store'])
            ->register();
    }
}

uses(GuardBuilderEnvironment::class);

it('gives the guard its own provider, broker and reset table', function (): void {
    expect(config('auth.guards.admin'))->toBe(['driver' => 'session', 'provider' => 'admins'])
        ->and(config('auth.providers.admins.model'))->toBe(Admin::class)
        ->and(config('auth.passwords.admins.table'))->toBe('admin_password_reset_tokens')
        ->and(AuthPreset::passwordBroker('admin'))->toBe('admins');
});

it('mounts the guard with its own names, middleware and dashboard', function (): void {
    $route = app('router')->getRoutes()->getByName('laranail-auth.admin.login');

    expect($route?->uri())->toBe('admin/auth/login')
        ->and($route?->gatherMiddleware())->toContain('cache.headers:no_store')
        ->and(app('router')->getRoutes()->getByName('laranail-auth.login')?->gatherMiddleware())->not->toContain('cache.headers:no_store')
        ->and(config('laranail.authkit-preset.guards.admin.redirects.after_login'))->toBe('/admin');
});

it('refuses a guard that would share accounts or reset tokens', function (Closure $declare): void {
    expect($declare)->toThrow(InvalidArgumentException::class);
})->with([
    'the primary guard'         => fn () => AuthPreset::addGuard(AuthPreset::guard())->model(Admin::class)->register(),
    'no model'                  => fn () => AuthPreset::addGuard('staff')->register(),
    "another guard's model"     => fn () => AuthPreset::addGuard('staff')->model(User::class)->register(),
    'a used reset table'        => fn () => AuthPreset::addGuard('staff')->model(GuardBuilderStaff::class)->resetTable('admin_password_reset_tokens')->register(),
    'a guard defined otherwise' => function (): void {
        config()->set('auth.guards.staff', ['driver' => 'session', 'provider' => 'users']);
        AuthPreset::addGuard('staff')->model(GuardBuilderStaff::class)->register();
    },
]);
