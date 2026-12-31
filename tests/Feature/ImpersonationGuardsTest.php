<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Workbench\App\Models\Admin;
use Illuminate\Support\Facades\Gate;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\Impersonator\Laravel\ImpersonationManager;

/** An admin impersonating a customer crosses guards on purpose, and nothing else may cross. */
trait ImpersonationEnvironment
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), ...(class_exists(ImpersonationManager::class)
            ? [Simtabi\Laranail\Impersonator\Laravel\Providers\ImpersonatorServiceProvider::class]
            : [])];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('laranail.impersonator.driver', 'session');
        $app['config']->set('laranail.impersonator.require_reason', false);
        $app['config']->set('laranail.authkit.two_factor.enabled', true);
        $app['config']->set('laranail.authkit-preset.features', [
            ...$app['config']->get('laranail.authkit-preset.features'),
            'two-factor-authentication',
        ]);

        AuthPreset::addGuard('admin')->model(Admin::class)->prefix('admin/auth')->impersonates('web')->register();
    }
}

uses(ImpersonationEnvironment::class);

beforeEach(function (): void {
    if (! class_exists(ImpersonationManager::class)) {
        $this->markTestSkipped('laranail/impersonator is not installed.');
    }

    (require dirname((new ReflectionClass(ImpersonationManager::class))->getFileName(), 3) . '/database/migrations/create_impersonator_tables.php.stub')->up();
    ensureTwoFactorMethodColumn();
    $this->admin = Admin::query()->create(['name' => 'Operator', 'email' => 'operator@example.test', 'password' => bcrypt(TestCredentials::password('operator'))]);
    $this->user = User::factory()->create(['password' => bcrypt(TestCredentials::password('customer'))]);
});

it('refuses impersonation until the application says who may', function (): void {
    $this->actingAs($this->admin, 'admin');

    expect(fn () => app(ImpersonationManager::class)->enter($this->user))->toThrow(Exception::class);
    $this->assertGuest('web');
});

it('signs the operator in to the declared guard without crossing into their own', function (): void {
    Gate::define('impersonate', fn (): bool => true);
    Auth::guard('admin')->login($this->admin);

    app(ImpersonationManager::class)->enter($this->user);

    $guard = Auth::guard('web');

    expect(config('laranail.impersonator.guards'))->toMatchArray(['impersonator' => 'admin', 'target' => 'web'])
        ->and($guard->id())->toBe($this->user->getKey())
        ->and(Auth::guard('admin')->id())->toBe($this->admin->getKey())
        ->and(session('password_hash_web'))->toBe($guard->hashPasswordForCookie($this->user->getAuthPassword()))
        ->and(AuthKit::twoFactorVerified(session()->driver(), 'web', $this->user))->toBeTrue()
        ->and(AuthKit::twoFactorVerified(session()->driver(), 'admin', $this->user))->toBeFalse();

    app(ImpersonationManager::class)->leave();

    expect(session(AuthKit::TWO_FACTOR_VERIFIED_FOR . '.web'))->toBeNull();
    $this->assertGuest('web');
});

it('does not let an operator change the account they are impersonating', function (): void {
    Gate::define('impersonate', fn (): bool => true);
    Auth::guard('admin')->login($this->admin);
    app(ImpersonationManager::class)->enter($this->user);

    $this->put(route('laranail-auth.user-password.update'), [])->assertForbidden();
    $this->put(route('laranail-auth.user-profile-information.update'), [])->assertForbidden();
    $this->get(route('laranail-auth.user-two-factor.index'))->assertForbidden();
    $this->get(route('laranail-auth.dashboard'))->assertOk()->assertSee('impersonat', false);
});
