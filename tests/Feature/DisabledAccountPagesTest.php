<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\AccountStatusInterface;

/** AuthKit's accounts switched off after sign-in: the preset's pages must refuse their sessions. */
beforeEach(function (): void {
    app()->instance(AccountStatusInterface::class, new class implements AccountStatusInterface
    {
        public function canSignIn(Authenticatable $user): bool
        {
            return false;
        }
    });

    $this->user = User::factory()->create();
});

it('refuses a signed-in page to a disabled account', function (string $route): void {
    $this->actingAs($this->user)->get(route($route))->assertForbidden();
})->with(['dashboard', 'user-password.edit', 'user-passkeys.index', 'password.confirm']);

it('lets a disabled account end its own session', function (): void {
    $this->actingAs($this->user)->post(route('logout'))->assertRedirect();

    $this->assertGuest();
});

it('puts every signed-in route behind the account check, except sign-out and the session lock', function (): void {
    $exempt = ['logout', 'user-lock.show', 'user-lock.store', 'user-lock.unlock', 'user-lock.code', 'user-lock.code.unlock'];
    $prefix = AuthPreset::routeNamePrefix();
    $checked = [];
    $seenExempt = [];

    foreach (Route::getRoutes() as $route) {
        $name = (string) $route->getName();
        $middleware = $route->gatherMiddleware();

        if (! str_starts_with($name, $prefix) || ! in_array('auth:' . AuthPreset::guard(), $middleware, true)) {
            continue;
        }

        $bare = substr($name, strlen($prefix));

        if (in_array($bare, $exempt, true)) {
            $seenExempt[] = $bare;

            continue;
        }

        expect(in_array('laranail-authkit-active', $middleware, true))->toBeTrue("{$name} does not check the account status");
        $checked[] = $bare;
    }

    expect(count($checked))->toBeGreaterThanOrEqual(20)
        ->and(array_values(array_diff($exempt, $seenExempt)))->toBe([]);
});
