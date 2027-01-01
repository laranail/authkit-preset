<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Workbench\App\Models\Admin;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

final class PrefixStaff extends Illuminate\Foundation\Auth\User {}

final class PrefixVendor extends Illuminate\Foundation\Auth\User {}

final class PrefixDesk extends Illuminate\Foundation\Auth\User {}

/** A guard may write its prefix in full or short, and say whether its name goes in front. */
trait GuardPrefixEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);

        AuthPreset::addGuard('admin')->model(Admin::class)->prefix('admin/auth', underGuard: true)->register();
        AuthPreset::addGuard('staff')->model(PrefixStaff::class)->prefix('auth')->register();
        AuthPreset::addGuard('vendor')->model(PrefixVendor::class)->prefix('backoffice', underGuard: true)->register();
        AuthPreset::addGuard('desk')->model(PrefixDesk::class)->domain('desk.example.com')->prefix('auth')->register();
    }
}

uses(GuardPrefixEnvironment::class);

it('answers where the prefix says', function (string $route, string $uri): void {
    expect(app('router')->getRoutes()->getByName($route)?->uri())->toBe($uri);
})->with([
    'written in full, not nested twice' => ['laranail-auth.admin.login', 'admin/auth/login'],
    'short, nested beside the primary'  => ['laranail-auth.staff.login', 'staff/auth/login'],
    'nested on request'                 => ['laranail-auth.vendor.login', 'vendor/backoffice/login'],
    'bare on its own host'              => ['laranail-auth.desk.login', 'auth/login'],
    'the primary, untouched'            => ['laranail-auth.login', 'auth/login'],
]);

it('keeps the nested pages in the guard session', function (): void {
    expect(AuthPreset::sessionGuardForPath('staff/auth/login'))->toBe('staff')
        ->and(AuthPreset::sessionGuardForPath('auth/login'))->toBeNull();
});

it('refuses a bare prefix when nesting is switched off', function (): void {
    config()->set('laranail.authkit-preset.guards.staff.prefix', 'auth');

    expect(fn () => AuthPreset::assertDistinctMounts())->toThrow(InvalidArgumentException::class);
});
