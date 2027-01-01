<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\Events\Dispatcher;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\LoginUserInterface;
use Simtabi\Laranail\AuthKit\Preset\Events\TwoFactorChallengeStarted;
use Simtabi\Laranail\AuthKit\Contracts\StartPasswordlessLoginInterface;
use Simtabi\Laranail\AuthKit\Contracts\VerifyPasswordlessCodeInterface;
use Simtabi\Laranail\AuthKit\Http\Requests\StartPasswordlessLoginRequest;

/** Sign-in by an emailed or texted code, ending in a browser session. */
class PasswordlessLoginController
{
    private const string CHALLENGE = 'laranail.authkit_preset.passwordless_challenge';

    public function __construct(private readonly Dispatcher $events) {}

    public function create(): View
    {
        return view(AuthPreset::view('passwordless-login'));
    }

    public function store(StartPasswordlessLoginRequest $request, StartPasswordlessLoginInterface $start): RedirectResponse
    {
        // The answer is the same whether or not the address is registered.
        $challenge = $start->execute($request->identifier(), $request->channel());
        $request->session()->put(self::CHALLENGE, $challenge->challengeToken);

        return redirect()->route(AuthPreset::routeNameForCurrentRoute('login.code.verify'));
    }

    public function show(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has(self::CHALLENGE)) {
            return redirect()->route(AuthPreset::routeNameForCurrentRoute('login.code'));
        }

        return view(AuthPreset::view('passwordless-code'));
    }

    public function verify(Request $request, VerifyPasswordlessCodeInterface $codes, LoginUserInterface $login): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']]);
        $token = $request->session()->get(self::CHALLENGE);
        $guard = AuthPreset::guardForCurrentRoute();

        if (! is_string($token)) {
            return redirect()->route(AuthPreset::routeNameForCurrentRoute('login.code'));
        }

        $verified = $codes->verify($token, $request->string('code')->toString());
        $request->session()->forget(self::CHALLENGE);

        abort_unless($verified->guard === $guard, 403);

        // A code proves a mailbox or a number. It is never the second factor.
        if ($verified->secondFactor) {
            $user = $verified->user;
            $request->session()->put(AuthKit::TWO_FACTOR_PENDING, ['user_id' => $user->getAuthIdentifier(), 'guard' => $guard, 'remember' => false]);
            $request->session()->regenerate();
            $this->events->dispatch(new TwoFactorChallengeStarted($user::class, (string) $user->getAuthIdentifier(), $guard));

            return redirect()->route(AuthPreset::routeNameForCurrentRoute('two-factor.challenge'));
        }

        $login->execute($verified->user, $guard);

        return redirect()->intended(AuthPreset::afterLoginRedirect());
    }
}
