<?php

declare(strict_types=1);

use Laravel\Fortify\FortifyServiceProvider;
use Illuminate\Contracts\Auth\StatefulGuard;

/**
 * Package discovery registers providers by package name, so laranail/authkit-preset comes before
 * laravel/fortify. TestCase registers Fortify first, which hid a binding Fortify overwrote.
 */
trait DiscoveryOrderEnvironment
{
    protected function getPackageProviders($app): array
    {
        $providers = array_values(array_diff(parent::getPackageProviders($app), [FortifyServiceProvider::class]));

        return [...$providers, FortifyServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
        $app['config']->set('laranail.authkit-preset.guards', [
            'admin' => ['prefix' => 'admin/auth', 'name' => 'admin.'],
        ]);
    }
}

uses(DiscoveryOrderEnvironment::class);

it('keeps the mount guard bound when Fortify registers after the preset', function (): void {
    Illuminate\Support\Facades\Route::get('/probe', fn (): string => app(StatefulGuard::class) === auth()->guard('admin') ? 'admin' : 'other')
        ->middleware('web')
        ->name('laranail-auth.admin.probe');
    Illuminate\Support\Facades\Route::get('/outside', fn (): string => app(StatefulGuard::class) === auth()->guard(config('fortify.guard')) ? 'fortify' : 'other')
        ->middleware('web')
        ->name('outside');

    $this->get('/probe')->assertOk()->assertSee('admin');
    $this->get('/outside')->assertOk()->assertSee('fortify');
});
