<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Middleware\Mount;

use Illuminate\Http\Request;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated as BaseRedirectIfAuthenticated;

/**
 * `guest:<guard>` for an additional mount: a signed-in visitor goes to that mount's dashboard,
 * not the primary one, which their guard cannot open.
 */
class RedirectIfAuthenticated extends BaseRedirectIfAuthenticated
{
    protected function redirectTo(Request $request): ?string
    {
        return route(AuthPreset::routeNameForCurrentRoute('dashboard'));
    }
}
