<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Middleware;

use Closure;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Symfony\Component\HttpFoundation\Response;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\Impersonator\Laravel\ImpersonationManager;

/**
 * An impersonated session is for looking at an account, not for taking it over: it cannot change
 * the account's credentials, or read its second-factor secrets. Signing out stays possible.
 */
final readonly class RefuseWhileImpersonating
{
    public function __construct(private ImpersonationManager $impersonation) {}

    public function handle(Request $request, Closure $next): Response
    {
        $name = (string) $request->route()?->getName();
        $ours = Str::startsWith($name, [...array_column(AuthPreset::mounts(), 'name'), AuthKit::apiRouteNamePrefix()]);
        $guarded = $ours && (str_contains($name, 'two-factor') || (! $request->isMethodSafe() && ! str_ends_with($name, 'logout')));

        abort_if($guarded && $this->impersonation->isImpersonating(), 403);

        return $next($request);
    }
}
