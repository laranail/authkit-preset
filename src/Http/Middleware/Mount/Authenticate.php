<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Middleware\Mount;

use Illuminate\Http\Request;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Illuminate\Auth\Middleware\Authenticate as BaseAuthenticate;

/**
 * `auth:<guard>` for an additional mount: a signed-out visitor goes to that mount's login page.
 *
 * Laravel's own sends every guard to the one `login` route, which signs in the primary population.
 * The class name ends in `Authenticate` because AuthKit's ActiveGuard reads the guard off it.
 */
class Authenticate extends BaseAuthenticate
{
    protected function redirectTo(Request $request): ?string
    {
        return route(AuthPreset::routeNameForCurrentRoute('login'));
    }
}
