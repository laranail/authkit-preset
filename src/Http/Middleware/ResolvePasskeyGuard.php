<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Contracts\Config\Repository;
use Symfony\Component\HttpFoundation\Response;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

/**
 * Points Laravel Passkeys' `passkeys.guard` and `passkeys.redirect` at the current mount while a
 * passkey request runs.
 *
 * Passkeys ships a single global guard setting. The preset's own passkey controllers resolve the
 * mount guard explicitly, but any callback or listener reached during the request reads this
 * config key, so keeping it synchronized prevents a secondary mount from leaking the primary one.
 * Restored in `finally` because a worker serves more than one request from the same container.
 */
final readonly class ResolvePasskeyGuard
{
    public function __construct(private Repository $config) {}

    public function handle(Request $request, Closure $next): Response
    {
        $previous = $this->config->get('passkeys.guard');
        $redirect = $this->config->get('passkeys.redirect');
        $this->config->set('passkeys.guard', AuthPreset::guardForCurrentRoute());
        // Set at boot to the primary mount's page, which another guard cannot open.
        $this->config->set('passkeys.redirect', AuthPreset::afterLoginRedirect());

        try {
            return $next($request);
        } finally {
            $this->config->set('passkeys.guard', $previous);
            $this->config->set('passkeys.redirect', $redirect);
        }
    }
}
