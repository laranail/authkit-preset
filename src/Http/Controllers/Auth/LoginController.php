<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use LogicException;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Simtabi\Laranail\AuthKit\Support\AuthResult;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\LoginUserInterface;
use Simtabi\Laranail\AuthKit\Contracts\TwoFactorAuthenticationInterface;
use Simtabi\Laranail\AuthKit\Http\Controllers\AbstractAttemptEmailPasswordLoginController;

class LoginController extends AbstractAttemptEmailPasswordLoginController
{
    public function __construct(
        private TwoFactorAuthenticationInterface $twoFactor,
        private \Illuminate\Contracts\Events\Dispatcher $events,
    ) {}

    public function create(): View
    {
        return view(view: AuthPreset::view(page: 'login'));
    }

    protected function guard(): string
    {
        return AuthPreset::guardForCurrentRoute();
    }

    protected function handlePassed(Request $request, AuthResult $result, LoginUserInterface $loginAction): mixed
    {
        // Only a passed result reaches here, and AuthResult::passed() is the one constructor that
        // takes a user. The property is nullable because the other three carry none, so the
        // invariant is stated rather than assumed: a null here is a dispatch bug in the parent.
        $user = $result->user;

        if ($user === null) {
            throw new LogicException('laranail/authkit-preset reached handlePassed() with no user on a passed AuthResult.');
        }

        if ($this->twoFactor->enabled($user)) {
            $request->session()->put(\Simtabi\Laranail\AuthKit\Support\AuthKit::TWO_FACTOR_PENDING, [
                'user_id'  => $user->getAuthIdentifier(),
                'guard'    => $this->guard(),
                'remember' => $request->boolean('remember'),
            ]);
            $request->session()->regenerate();
            $this->events->dispatch(new \Simtabi\Laranail\AuthKit\Preset\Events\TwoFactorChallengeStarted($user::class, (string) $user->getAuthIdentifier(), $this->guard()));

            // Same gate, whichever representation the caller asked for. A fetch client cannot
            // usefully follow a 302 to a browser page, so it is told a challenge is required and
            // where to send the user. Either way nobody is signed in on credentials alone.
            if ($request->expectsJson()) {
                return $this->jsonResponse(
                    status: 'two-factor-required',
                    data: ['challenge_url' => route(AuthPreset::routeNameForCurrentRoute('two-factor.challenge'))],
                    code: 202,
                );
            }

            return redirect()->route(AuthPreset::routeNameForCurrentRoute('two-factor.challenge'));
        }

        return parent::handlePassed($request, $result, $loginAction);
    }
}
