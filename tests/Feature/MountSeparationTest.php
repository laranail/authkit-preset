<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

/**
 * A two-factor sign-in waiting on one guard cannot be finished on another guard's page, and the
 * two guards' accounts do not share a request budget.
 */
trait MountSeparationEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
        $app['config']->set('laranail.authkit-preset.guards', [
            'admin' => ['prefix' => 'admin/auth', 'name' => 'admin.'],
        ]);
        $app['config']->set('laranail.authkit.two_factor.enabled', true);
        $app['config']->set('laranail.authkit-preset.features', [
            ...$app['config']->get('laranail.authkit-preset.features'),
            'two-factor-authentication',
        ]);
    }
}

uses(MountSeparationEnvironment::class);

beforeEach(function (): void {
    ensureTwoFactorMethodColumn();
    $this->user = User::factory()->create(['password' => bcrypt(TestCredentials::password())]);
    $this->pending = [AuthKit::TWO_FACTOR_PENDING => ['guard' => 'web', 'user_id' => $this->user->getKey(), 'remember' => false]];
});

it('does not show one guard pending challenge on another mount', function (): void {
    $this->withSession($this->pending)->get(route('laranail-auth.admin.two-factor.challenge'))
        ->assertRedirect(route('laranail-auth.admin.login'));
});

it('does not finish one guard pending challenge on another mount', function (): void {
    $this->withSession($this->pending)->post(route('laranail-auth.admin.two-factor.challenge.verify'), ['code' => '123456'])
        ->assertRedirect(route('laranail-auth.admin.login'));

    $this->assertGuest('web');
});

it('gives each mount its own request budget for the same account id', function (): void {
    $throttle = static fn (string $name): array => array_values(array_filter(
        Route::getRoutes()->getByName($name)->gatherMiddleware(),
        static fn (mixed $middleware): bool => is_string($middleware) && str_starts_with($middleware, 'throttle:'),
    ));

    expect($throttle('laranail-auth.admin.login.store'))->not->toBe($throttle('laranail-auth.login.store'));
});
