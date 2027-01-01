<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

/**
 * Keeps a password confirmation to the mount it was given on.
 *
 * Laravel records a confirmation as one session timestamp with no guard or account on it, so with
 * more than one mount a web user's confirmation also satisfied `password.confirm` on the admin
 * mount. Each confirmation made on a mounted route is stamped with its guard and account, and a
 * mounted route ignores one stamped for anybody else.
 *
 * A confirmation with no stamp, recorded by a route outside the mounts, counts on the primary mount
 * only. An application with a single mount is not affected at all.
 */
final readonly class ScopePasswordConfirmation
{
    private const string CONFIRMED_AT = 'auth.password_confirmed_at';

    private const string STAMP = 'laranail-authkit-preset.password_confirmation';

    public function __construct(private AuthFactory $auth) {}

    public function handle(Request $request, Closure $next): Response
    {
        $guard = AuthPreset::mountGuardForCurrentRoute();

        if ($guard === null || ! $request->hasSession() || count(AuthPreset::mounts()) < 2) {
            return $next($request);
        }

        $id = $this->auth->guard($guard)->id();

        if ($id !== null && ! $this->countsFor($request, $guard, (string) $id)) {
            $request->session()->forget(self::CONFIRMED_AT);
        }

        $before = $request->session()->get(self::CONFIRMED_AT);
        $response = $next($request);
        $after = $request->session()->get(self::CONFIRMED_AT);
        $id = $this->auth->guard($guard)->id();

        if ($after !== null && $after !== $before && $id !== null) {
            $request->session()->put(self::STAMP, ['guard' => $guard, 'id' => (string) $id, 'at' => $after]);
        }

        return $response;
    }

    private function countsFor(Request $request, string $guard, string $id): bool
    {
        $stamp = $request->session()->get(self::STAMP);

        if (! is_array($stamp) || ($stamp['at'] ?? null) !== $request->session()->get(self::CONFIRMED_AT)) {
            // Confirmed outside the mounts: nobody can say for which guard, so only the primary,
            // whose pages Laravel's own confirmation already serves, accepts it.
            return $guard === AuthPreset::guard();
        }

        return ($stamp['guard'] ?? null) === $guard && ($stamp['id'] ?? null) === $id;
    }
}
