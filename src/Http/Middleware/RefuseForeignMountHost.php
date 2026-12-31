<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

/**
 * A mount without a domain answers on every host, so it would serve its pages -- registration
 * included -- on a host another mount claims, wherever that mount has no route of its own. 404 there.
 *
 * `:primary` lets the primary mount's own host through, for routes that are the primary guard's: the
 * REST API.
 */
final readonly class RefuseForeignMountHost
{
    public function handle(Request $request, Closure $next, ?string $allow = null): Response
    {
        $claimed = AuthPreset::mountDomains();

        if ($allow === 'primary') {
            $claimed = array_diff($claimed, array_column(array_slice(AuthPreset::mounts(), 0, 1), 'domain'));
        }

        abort_if(in_array(strtolower($request->getHost()), $claimed, true), 404);

        return $next($request);
    }
}
