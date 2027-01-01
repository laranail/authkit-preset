<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Illuminate\Contracts\Auth\Authenticatable;
use Symfony\Component\HttpFoundation\Response;
use Simtabi\Laranail\AuthKit\Support\CurrentGuard;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\TwoFactorAuthenticationInterface;

/**
 * AuthKit's two-factor requirement, for browser pages.
 *
 * Where the account's guard requires a factor, an account without one is sent to enrol, and a
 * session that never answered the factor it holds -- one restored from a remember-me cookie, say --
 * is signed out so the next sign-in asks for it. `:enrolling` is for the enrolment pages
 * themselves: it lets an account without a factor through.
 */
final readonly class RequireTwoFactorEnrolment
{
    public const string ALIAS = 'laranail-authkit-preset-two-factor';

    public function __construct(
        private TwoFactorAuthenticationInterface $twoFactor,
        private CurrentGuard $currentGuard,
    ) {}

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $user = $request->user();

        if (! $user instanceof Authenticatable) {
            return $next($request);
        }

        $guard = $this->currentGuard->sessionGuardFor($user) ?? $this->currentGuard->name();

        if (! AuthKit::twoFactorRequired($guard)) {
            return $next($request);
        }

        if (! $this->twoFactor->enabled($user)) {
            return $mode === 'enrolling' ? $next($request) : $this->refuse(
                $request,
                'two_factor_enrolment_required',
                'two_factor_required',
                AuthPreset::routeNameForGuard($guard, 'user-two-factor.index'),
            );
        }

        if (! $request->hasSession() || ! AuthKit::twoFactorVerified($request->session(), $guard, $user)) {
            AuthPreset::signOutExpired($guard);

            return $this->refuse($request, 'mfa_required', 'mfa_required', AuthPreset::routeNameForGuard($guard, 'login'));
        }

        return $next($request);
    }

    private function refuse(Request $request, string $reason, string $message, string $route): Response
    {
        if ($request->expectsJson()) {
            return new JsonResponse(['status' => $reason, 'message' => __("laranail/authkit::messages.{$message}")], 403);
        }

        return redirect()->guest(route($route))->with('status', __("laranail/authkit::messages.{$message}"));
    }
}
