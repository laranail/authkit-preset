<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\SessionManager;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Contracts\Config\Repository as Config;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

/**
 * Picks the session cookie before the session starts: a path under a mount's `session_paths` gets
 * that guard's own, so two guards on one host share no session data.
 *
 * Global, and it sets the name on every request, matched or not: a long-running worker keeps the
 * session store between requests.
 */
final class SelectGuardSession
{
    private ?string $default = null;

    public function __construct(
        private readonly Config $config,
        private readonly SessionManager $sessions,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->default ??= (string) $this->config->get('session.cookie');
        $guard = AuthPreset::sessionGuardForPath($request->path());
        $cookie = $guard === null ? $this->default : $this->default . '_' . $guard;

        $this->config->set('session.cookie', $cookie);
        $this->sessions->driver()->setName($cookie);

        return $next($request);
    }
}
