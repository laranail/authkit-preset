<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\AuthKit\Preset\Features;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\ValidateCaptcha;
use Simtabi\Laranail\AuthKit\Http\Controllers\Api\LoginController as ApiLoginController;
use Simtabi\Laranail\AuthKit\Http\Controllers\Api\RegisterController as ApiRegisterController;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth\LoginController as WebLoginController;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth\RegisterController as WebRegisterController;

it(description: 'registers the dashboard route', closure: function (): void {
    $route = Route::getRoutes()->getByName(AuthPreset::routeName('dashboard'));

    expect($route)->not->toBeNull()
        ->and($route->uri())->toBe('dashboard')
        ->and($route->gatherMiddleware())->toContain('auth:' . config('laranail.authkit-preset.guard'));
});

it(description: 'registers login, registration, and API routes when features are enabled', closure: function (): void {
    $routes = Route::getRoutes()->getRoutesByName();

    expect(value: $routes)->toHaveKey(key: AuthPreset::routeName('login'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('login.store'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('register'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('register.store'))
        ->and(value: $routes)->toHaveKey(key: AuthKit::apiRouteNamePrefix() . 'login')
        ->and(value: $routes)->toHaveKey(key: AuthKit::apiRouteNamePrefix() . 'register');
});

it(description: 'throttles sensitive authentication submissions', closure: function (): void {
    foreach ([WebLoginController::class, WebRegisterController::class, ApiLoginController::class, ApiRegisterController::class] as $controller) {
        $route = collect(Route::getRoutes()->getRoutes())->first(
            fn ($route): bool => $route->getActionName() === $controller . '@store',
        );

        expect($route)->not->toBeNull();

        // The web routes carry `throttle:10,1`. authkit's API routes carry a keyed form of it, or,
        // from the release that made them configurable, a named `laranail-authkit-*` limiter it
        // registers -- so accept either, and require the named one to exist.
        $throttle = collect($route->gatherMiddleware())->first(
            fn (mixed $middleware): bool => is_string($middleware) && ($middleware === 'throttle:10,1'
                || str_starts_with($middleware, 'throttle:10,1,')
                || str_starts_with($middleware, 'throttle:laranail-authkit-')),
        );

        expect($throttle)->not->toBeNull();

        if (str_starts_with((string) $throttle, 'throttle:laranail-authkit-')) {
            expect(app(Illuminate\Cache\RateLimiter::class)->limiter(substr((string) $throttle, strlen('throttle:'))))->not->toBeNull();
        }
    }
});

it(description: 'validates captcha on web login submissions', closure: function (): void {
    $route = collect(Route::getRoutes()->getRoutes())->first(
        fn ($route): bool => $route->getActionName() === WebLoginController::class . '@store',
    );

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain(ValidateCaptcha::class);
});

it(description: 'registers Fortify password reset routes when feature is enabled', closure: function (): void {
    config()->set(key: 'laranail.authkit-preset.features', value: array_merge(
        config(key: 'laranail.authkit-preset.features'),
        [Features::passwordReset()],
    ));

    $routes = Route::getRoutes()->getRoutesByName();

    expect(value: $routes)->toHaveKey(key: AuthPreset::routeName('password.request'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('password.email'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('password.reset'));
});

it(description: 'registers Fortify email verification routes when feature is enabled', closure: function (): void {
    config()->set(key: 'laranail.authkit-preset.features', value: array_merge(
        config(key: 'laranail.authkit-preset.features'),
        [Features::emailVerification()],
    ));

    $routes = Route::getRoutes()->getRoutesByName();

    expect(value: $routes)->toHaveKey(key: AuthPreset::routeName('verification.notice'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('verification.verify'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('verification.send'));
});

it(description: 'registers password update routes when feature is enabled', closure: function (): void {
    $routes = Route::getRoutes()->getRoutesByName();

    expect(value: $routes)->toHaveKey(key: AuthPreset::routeName('user-password.edit'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('user-password.update'))
        ->and(value: $routes)->toHaveKey(key: AuthKit::apiRouteNamePrefix() . 'user-password.update');
});

it(description: 'registers profile information update routes when feature is enabled', closure: function (): void {
    $routes = Route::getRoutes()->getRoutesByName();

    expect(value: $routes)->toHaveKey(key: AuthPreset::routeName('user-profile-information.edit'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('user-profile-information.update'))
        ->and(value: $routes)->toHaveKey(key: AuthKit::apiRouteNamePrefix() . 'user-profile-information.update');
});

it(description: 'registers the passkey management page and Fortify passkey routes', closure: function (): void {
    $routes = Route::getRoutes()->getRoutesByName();

    expect(value: $routes)->toHaveKey(key: AuthPreset::routeName('user-passkeys.index'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('passkey.login-options'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('passkey.login'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('passkey.confirm-options'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('passkey.confirm'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('passkey.registration-options'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('passkey.store'))
        ->and(value: $routes)->toHaveKey(key: AuthPreset::routeName('passkey.destroy'))
        ->and(value: $routes)->not->toHaveKey(key: AuthKit::apiRouteNamePrefix() . 'passkey.login');
});
