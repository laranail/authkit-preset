<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Closure;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Simtabi\Laranail\AuthKit\Enums\SessionVerdict;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\SessionStatesInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

/**
 * The lock page: lock this browser without signing out, and unlock it with the password or with an
 * emailed code.
 *
 * The lock is AuthKit's (`SessionStatesInterface`), the same one its API locks a token with, so an
 * idle lock set in AuthKit's configuration reaches the browser too. Unlocking keeps the session:
 * nothing open is lost and no second factor is asked again. A wrong password counts toward the
 * account's sign-in lockout and a wrong code against its code budget, exactly as on the API, so a
 * locked browser left on a desk cannot be used to guess either.
 */
final class SessionLockController
{
    use ResolvesAuthenticatedUser;

    public function __construct(private SessionStatesInterface $sessions) {}

    public function show(Request $request): View|RedirectResponse
    {
        // Reading the lock is not activity, so leaving this page open does not keep the session alive.
        if (! $this->sessions->status($request)['locked']) {
            return redirect()->intended(AuthPreset::afterLoginRedirect());
        }

        return view(AuthPreset::view('session-locked'));
    }

    /** Lock now, from the menu: the browser stays signed in and asks for the password to go on. */
    public function store(Request $request): RedirectResponse
    {
        $this->sessions->lock($request);

        return redirect()->route(AuthPreset::routeNameForCurrentRoute('user-lock.show'));
    }

    public function unlock(Request $request): RedirectResponse
    {
        $input = $request->validate(['password' => ['required', 'string']]);
        $user = $this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute());

        return $this->release('password', fn (): SessionVerdict => $this->sessions->unlock($request, $user, $input['password']));
    }

    /** With a code sent from this page (`user-lock.code`), for an account with no password of its own. */
    public function unlockWithCode(Request $request): RedirectResponse
    {
        $input = $request->validate(['code' => ['required', 'string', 'max:64']]);
        $user = $this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute());

        return $this->release('code', fn (): SessionVerdict => $this->sessions->unlockWithCode($request, $user, $input['code']));
    }

    /** @param Closure(): SessionVerdict $unlock throws a validation error when the proof is wrong */
    private function release(string $field, Closure $unlock): RedirectResponse
    {
        try {
            $verdict = $unlock();
        } catch (TooManyRequestsHttpException $exception) {
            // The account locked, or the code budget ran out: said on the page, not as an error page.
            return back()->withErrors([$field => $exception->getMessage()]);
        }

        if ($verdict === SessionVerdict::Expired) {
            // AuthKit has signed the browser out: its lifetime ended, which no password extends.
            AuthPreset::signOutExpired(AuthPreset::guardForCurrentRoute());

            return redirect()->to(AuthPreset::signInUrl())->with('status', __('laranail/authkit::messages.session_expired'));
        }

        return redirect()->intended(AuthPreset::afterLoginRedirect());
    }
}
