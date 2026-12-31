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
 */
final readonly class RefuseForeignMountHost
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(in_array(strtolower($request->getHost()), AuthPreset::mountDomains(), true), 404);

        return $next($request);
    }
}
