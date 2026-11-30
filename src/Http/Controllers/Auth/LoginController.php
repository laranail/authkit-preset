<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Simtabi\Laranail\AuthKit\Support\AuthResult;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\LoginUserInterface;
use Simtabi\Laranail\AuthKit\Services\TwoFactorAuthentication;
use Simtabi\Laranail\AuthKit\Http\Controllers\AbstractAttemptEmailPasswordLoginController;

class LoginController extends AbstractAttemptEmailPasswordLoginController
{
    public function __construct(
        private TwoFactorAuthentication $twoFactor,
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
        if ($this->twoFactor->enabled($result->user)) {
            $request->session()->put('authkit.two_factor_pending', [
                'user_id'  => $result->user->getAuthIdentifier(),
                'guard'    => $this->guard(),
                'remember' => $request->boolean('remember'),
            ]);
            $request->session()->regenerate();
            $this->events->dispatch(new \Simtabi\Laranail\AuthKit\Preset\Events\TwoFactorChallengeStarted($result->user::class, (string) $result->user->getAuthIdentifier(), $this->guard()));

            // Same gate, whichever representation the caller asked for. A fetch client cannot
            // usefully follow a 302 to a browser page, so it is told a challenge is required and
            // where to send the user. Either way nobody is signed in on credentials alone.
            if ($request->expectsJson()) {
                return $this->jsonResponse(
                    status: 'two-factor-required',
                    data: ['challenge_url' => route(AuthPreset::routeName('two-factor.challenge'))],
                    code: 202,
                );
            }

            return redirect()->route(AuthPreset::routeName('two-factor.challenge'));
        }

        return parent::handlePassed($request, $result, $loginAction);
    }
}
