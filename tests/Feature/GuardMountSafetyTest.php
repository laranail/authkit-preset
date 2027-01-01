<?php

declare(strict_types=1);

use Laravel\Fortify\Features;
use Workbench\App\Models\User;
use Workbench\App\Models\Admin;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

final class VerifiedStaff extends Illuminate\Foundation\Auth\User implements MustVerifyEmail
{
    protected $table = 'users';
}

/** What a guard's mount refuses, and what requiring a verified address covers. */
trait GuardMountSafetyEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('fortify.features', [...$app['config']->get('fortify.features', []), Features::emailVerification()]);

        AuthPreset::addGuard('admin')->model(Admin::class)->prefix('admin/auth')->dashboard('/admin')->register();
        AuthPreset::addGuard('staff')->model(VerifiedStaff::class)->prefix('staff/auth')->requireVerifiedEmail()->register();
    }
}

uses(GuardMountSafetyEnvironment::class);

it('gives each guard its own mount', function (): void {
    expect(config('auth.guards.admin.provider'))->toBe('admins')
        ->and(config('auth.guards.staff.provider'))->toBe('staff')
        ->and(route('laranail-auth.admin.login', absolute: false))->toBe('/admin/auth/login')
        ->and(route('laranail-auth.staff.login', absolute: false))->toBe('/staff/auth/login');
});

it('sends an unverified user to their own mount and leaves the sign-in pages open', function (): void {
    $this->get('/staff/auth/login')->assertOk();

    $staff = (new VerifiedStaff)->forceFill(['id' => 7, 'email' => 'staff@example.com', 'email_verified_at' => null]);

    $this->actingAs($staff, 'staff')->get('/staff/auth/dashboard')
        ->assertRedirect(route('laranail-auth.staff.verification.notice'));

    $this->actingAs($staff, 'staff')->get('/staff/auth/email/verify')->assertOk();
});

it('refuses mount middleware that would lock the sign-in pages', function (string $middleware): void {
    expect(fn () => AuthPreset::addGuard('partner')->model(VerifiedStaff::class)->middleware([$middleware])->register())
        ->toThrow(InvalidArgumentException::class);
})->with(['verified', 'auth', 'auth:partner', 'password.confirm']);

it('refuses to require verification of a model that cannot be verified', function (): void {
    expect(fn () => AuthPreset::addGuard('partner')->model(Illuminate\Foundation\Auth\User::class)->requireVerifiedEmail()->register())
        ->toThrow(InvalidArgumentException::class);
});

it('refuses two mounts on one path even with no host configured', function (): void {
    config()->set('laranail.authkit-preset.guards.admin.prefix', AuthPreset::webPrefix());

    expect(fn () => AuthPreset::assertDistinctMounts())->toThrow(InvalidArgumentException::class);
});

it('refuses a guard registered after boot, which would have no pages', function (): void {
    expect(fn () => AuthPreset::addGuard('partner')->model(Illuminate\Foundation\Auth\User::class)->register())
        ->toThrow(LogicException::class, 'register()');
});
