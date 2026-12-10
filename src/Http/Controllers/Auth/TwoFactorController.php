<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use BaconQrCode\Writer;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use BaconQrCode\Renderer\ImageRenderer;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Illuminate\Validation\ValidationException;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\LoginUserInterface;
use Simtabi\Laranail\AuthKit\Contracts\TwoFactorAuthenticationInterface;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

final class TwoFactorController
{
    use ResolvesAuthenticatedUser;

    public function __construct(
        private \Illuminate\Contracts\Auth\Factory $auth,
        private \Illuminate\Contracts\Events\Dispatcher $events,
    ) {}

    public function index(Request $request, TwoFactorAuthenticationInterface $twoFactor): View
    {
        $user = $this->authenticatedUser($request, AuthPreset::guardForCurrentRoute());

        return view(AuthPreset::view('two-factor-settings'), [
            'enabled'           => $twoFactor->enabled($user),
            'recoveryCodeCount' => count($twoFactor->recoveryCodes($user)),
        ]);
    }

    public function begin(Request $request, TwoFactorAuthenticationInterface $twoFactor): View|RedirectResponse
    {
        $user = $this->authenticatedUser($request, AuthPreset::guardForCurrentRoute());

        if ($twoFactor->enabled($user)) {
            return redirect()->route(AuthPreset::routeNameForCurrentRoute('user-two-factor.index'));
        }

        $setup = $twoFactor->begin($user);

        return view(AuthPreset::view('two-factor-setup'), [
            ...$setup,
            'qrCodeSvg' => $this->qrCodeSvg($setup['qr_code_url']),
        ]);
    }

    public function confirm(Request $request, TwoFactorAuthenticationInterface $twoFactor): View
    {
        $request->validate(['code' => ['required', 'string', 'size:6', 'regex:/^\d{6}$/']]);
        $codes = $twoFactor->confirm($this->authenticatedUser($request, AuthPreset::guardForCurrentRoute()), $request->string('code')->toString());

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'The authenticator code is invalid.']);
        }

        return view(AuthPreset::view('two-factor-recovery-codes'), ['recoveryCodes' => $codes]);
    }

    public function disable(Request $request, TwoFactorAuthenticationInterface $twoFactor): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'min:6', 'max:21']]);
        $user = $this->authenticatedUser($request, AuthPreset::guardForCurrentRoute());

        if (! $twoFactor->verify($user, $request->string('code')->toString())) {
            throw ValidationException::withMessages(['code' => 'The authenticator or recovery code is invalid.']);
        }

        $twoFactor->disable($user);

        return redirect()->route(AuthPreset::routeNameForCurrentRoute('user-two-factor.index'))->with('status', 'two-factor-disabled');
    }

    public function regenerateRecoveryCodes(Request $request, TwoFactorAuthenticationInterface $twoFactor): View
    {
        $request->validate(['code' => ['required', 'string', 'min:6', 'max:21']]);
        $user = $this->authenticatedUser($request, AuthPreset::guardForCurrentRoute());

        if (! $twoFactor->verify($user, $request->string('code')->toString())) {
            throw ValidationException::withMessages(['code' => 'The authenticator or recovery code is invalid.']);
        }

        return view(AuthPreset::view('two-factor-recovery-codes'), [
            'recoveryCodes' => $twoFactor->rotateRecoveryCodes($user),
        ]);
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        $pending = $request->session()->get(AuthKit::TWO_FACTOR_PENDING);

        if (! is_array($pending)) {
            return redirect()->route(AuthPreset::routeNameForCurrentRoute('login'));
        }

        return view(AuthPreset::view('two-factor-challenge'));
    }

    public function verifyChallenge(Request $request, TwoFactorAuthenticationInterface $twoFactor, LoginUserInterface $login): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'min:6', 'max:21']]);
        $pending = $request->session()->get(AuthKit::TWO_FACTOR_PENDING);

        if (! is_array($pending) || ! isset($pending['guard'], $pending['user_id'])) {
            return redirect()->route(AuthPreset::routeNameForCurrentRoute('login'));
        }

        $guard = $this->auth->guard($pending['guard']);
        $user = $guard->getProvider()->retrieveById($pending['user_id']);

        if ($user === null || ! $twoFactor->verify($user, $request->string('code')->toString())) {
            if ($user !== null) {
                $this->events->dispatch(new \Simtabi\Laranail\AuthKit\Preset\Events\TwoFactorChallengeFailed($user::class, (string) $user->getAuthIdentifier(), $pending['guard']));
            }

            throw ValidationException::withMessages(['code' => 'The authenticator or recovery code is invalid.']);
        }

        // The pending sign-in is spent before the login, so a refusal there cannot be retried with
        // the same code. AuthKit's LoginUser signs in the way every other path does: it refuses a
        // disabled account, regenerates the session and dispatches SessionAuthenticated.
        $request->session()->forget(AuthKit::TWO_FACTOR_PENDING);
        $login->execute($user, (string) $pending['guard'], (bool) ($pending['remember'] ?? false));
        $request->session()->put('authkit.two_factor_verified', true);
        $this->events->dispatch(new \Simtabi\Laranail\AuthKit\Preset\Events\TwoFactorChallengeCompleted($user::class, (string) $user->getAuthIdentifier(), $pending['guard']));

        return redirect()->intended(AuthPreset::afterLoginRedirect());
    }

    private function qrCodeSvg(string $url): string
    {
        $renderer = new ImageRenderer(
            new RendererStyle(192),
            new SvgImageBackEnd,
        );

        return (new Writer($renderer))->writeString($url);
    }
}
