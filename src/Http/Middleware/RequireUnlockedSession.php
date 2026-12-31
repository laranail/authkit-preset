<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Simtabi\Laranail\AuthKit\Enums\SessionVerdict;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\SessionStatesInterface;

/**
 * AuthKit's session lock and lifetime, for the preset's pages.
 *
 * AuthKit's own `laranail-authkit-unlocked` middleware answers JSON, which suits its API and leaves a
 * browser on a bare 423. This asks the same `SessionStatesInterface` and answers with a page: a
 * locked browser goes to the lock page, and back to what it asked for once unlocked; an ended one,
 * which AuthKit has already signed out, goes to sign in again. A request that expects JSON, such as
 * the passkey ceremony's, gets AuthKit's JSON answer.
 *
 * Each request it lets through counts as activity, which is what keeps an open page from locking.
 */
final readonly class RequireUnlockedSession
{
    public function __construct(private SessionStatesInterface $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        return match ($this->sessions->inspect($request)) {
            SessionVerdict::Active  => $next($request),
            SessionVerdict::Locked  => $this->locked($request),
            SessionVerdict::Expired => $this->expired($request),
        };
    }

    private function locked(Request $request): Response
    {
        if ($request->expectsJson()) {
            return $this->json('session_locked', 423);
        }

        // guest() remembers the page that was asked for, so unlocking returns to it.
        return redirect()->guest(route(AuthPreset::routeNameForCurrentRoute('user-lock.show')));
    }

    private function expired(Request $request): Response
    {
        AuthPreset::signOutExpired(AuthPreset::guardForCurrentRoute());

        if ($request->expectsJson()) {
            return $this->json('session_expired', 401);
        }

        return redirect()->to(AuthPreset::signInUrl())->with('status', __('laranail/authkit::messages.session_expired'));
    }

    private function json(string $reason, int $status): JsonResponse
    {
        return response()->json([
            'status' => 'failed',
            'data'   => ['reason' => $reason, 'message' => __("laranail/authkit::messages.{$reason}")],
        ], $status);
    }
}
