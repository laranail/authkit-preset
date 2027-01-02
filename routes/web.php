<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\RefuseForeignMountHost;

/*
|--------------------------------------------------------------------------
| Web routes, mounted once per user population
|--------------------------------------------------------------------------
|
| An application with more than one kind of user -- customers on the `web` guard, staff on an
| `admin` guard -- needs the same authentication routes for each, separated by URL and by route
| name. Previously the guard was a scalar and the group was registered once, so a second
| population had nowhere to mount: the actions already take a $guard and are guard-agnostic, and
| only this wiring was single-guard.
|
| Each mount requires the same file rather than duplicating it, so a route added for one
| population cannot be forgotten for the others.
|
| A mount may also have its own host. Those are registered first: the router takes the first
| match, and a mount without a host would otherwise answer their URLs.
|
*/

AuthPreset::assertDistinctMounts();
AuthPreset::assertAccountAreas();

$mounts = AuthPreset::mounts();
usort($mounts, static fn (array $left, array $right): int => isset($right['domain']) <=> isset($left['domain']));

foreach ($mounts as $mount) {
    $prefix = $mount['prefix'];
    $guard = $mount['guard'];
    $isPrimaryMount = $mount['primary'];
    $domain = $mount['domain'] ?? null;

    $register = static function () use ($mount, $prefix, $guard, $isPrimaryMount): void {
        // Positional, not named: Route::name() resolves through RouteRegistrar::__call, which reads
        // $parameters[0]. A named argument leaves that slot empty and the value degrades to true, so
        // every route silently gained a "1" name prefix -- route('login') became route('1login').
        Route::name($mount['name'])->group(function () use ($prefix, $guard, $isPrimaryMount): void {
            $publishedMount = __DIR__ . '/laranail-authkit-preset-web-mount.php';
            require is_file($publishedMount) ? $publishedMount : __DIR__ . '/web-mount.php';

            // Inside the same group as the sign-in pages, so they share one host.
            if (AuthPreset::accountArea($guard) !== null) {
                $publishedAccount = __DIR__ . '/laranail-authkit-preset-web-account.php';
                require is_file($publishedAccount) ? $publishedAccount : __DIR__ . '/web-account.php';
            }
        });
    };

    $middleware = AuthPreset::mountMiddleware($guard);

    if ($middleware !== []) {
        $inner = $register;
        $register = static fn () => Route::middleware($middleware)->group($inner);
    }

    if ($domain !== null) {
        Route::domain($domain)->group($register);
    } elseif (AuthPreset::mountDomains() !== []) {
        Route::middleware(RefuseForeignMountHost::class)->group($register);
    } else {
        $register();
    }
}

// Added after the routes exist, so it runs behind their own `auth`, and a published web-mount file
// is covered as long as it keeps the route names.
foreach ($mounts as $mount) {
    AuthPreset::requireVerifiedEmailOn($mount);
}
