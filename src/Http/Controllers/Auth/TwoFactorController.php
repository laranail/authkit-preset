<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use ReflectionMethod;
use BaconQrCode\Writer;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\Auth\Factory;
use BaconQrCode\Renderer\ImageRenderer;
use Illuminate\Contracts\Events\Dispatcher;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\LoginUserInterface;
use Simtabi\Laranail\AuthKit\Contracts\AccountLockoutInterface;
use Simtabi\Laranail\AuthKit\Preset\Events\TwoFactorChallengeFailed;
use Simtabi\Laranail\AuthKit\Preset\Events\TwoFactorChallengeCompleted;
use Simtabi\Laranail\AuthKit\Contracts\TwoFactorAuthenticationInterface;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

final class TwoFactorController
{
    use ResolvesAuthenticatedUser;

    public function __construct(
        private Factory $auth,
        private Dispatcher $events,
        private AccountLockoutInterface $lockout,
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
            return redirect()->route(AuthPreset::accountRouteOr('account-area.security.two-factor', 'user-two-factor.index'));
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
        $guard = AuthPreset::guardForCurrentRoute();
        $user = $this->authenticatedUser($request, $guard);
        $this->lockout->assertUnlocked($user, $guard);

        $codes = $twoFactor->confirm($user, $request->string('code')->toString());

        if ($codes === null) {
            $this->refuseCode($user, $guard);

            throw ValidationException::withMessages(['code' => 'The authenticator code is invalid.']);
        }

        $this->lockout->recordSuccess($user, $guard);
        // Enrolling proved the factor, so the requirement is met without a second sign-in.
        AuthKit::markTwoFactorVerified($request->session(), $guard, $user);

        return view(AuthPreset::view('two-factor-recovery-codes'), ['recoveryCodes' => $codes]);
    }

    public function disable(Request $request, TwoFactorAuthenticationInterface $twoFactor): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'min:6', 'max:21']]);
        $guard = AuthPreset::guardForCurrentRoute();
        $user = $this->authenticatedUser($request, $guard);
        $this->lockout->assertUnlocked($user, $guard);

        if (! $twoFactor->verifyStepUp($user, $request->string('code')->toString())) {
            $this->refuseCode($user, $guard, $this->coreCountsFailures());

            throw ValidationException::withMessages(['code' => 'The authenticator or recovery code is invalid.']);
        }

        $this->lockout->recordSuccess($user, $guard);
        $twoFactor->disable($user);

        return redirect()->route(AuthPreset::accountRouteOr('account-area.security.two-factor', 'user-two-factor.index'))->with('status', 'two-factor-disabled');
    }

    public function regenerateRecoveryCodes(Request $request, TwoFactorAuthenticationInterface $twoFactor): View
    {
        $request->validate(['code' => ['required', 'string', 'min:6', 'max:21']]);
        $guard = AuthPreset::guardForCurrentRoute();
        $user = $this->authenticatedUser($request, $guard);
        $this->lockout->assertUnlocked($user, $guard);

        if (! $twoFactor->verifyStepUp($user, $request->string('code')->toString())) {
            $this->refuseCode($user, $guard, $this->coreCountsFailures());

            throw ValidationException::withMessages(['code' => 'The authenticator or recovery code is invalid.']);
        }

        $this->lockout->recordSuccess($user, $guard);

        return view(AuthPreset::view('two-factor-recovery-codes'), [
            'recoveryCodes' => $twoFactor->rotateRecoveryCodes($user),
        ]);
    }

    public function challenge(Request $request): View|RedirectResponse
    {
        $pending = $request->session()->get(AuthKit::TWO_FACTOR_PENDING);

        if (! is_array($pending) || ($pending['guard'] ?? null) !== AuthPreset::guardForCurrentRoute()) {
            return redirect()->route(AuthPreset::routeNameForCurrentRoute('login'));
        }

        return view(AuthPreset::view('two-factor-challenge'));
    }

    public function verifyChallenge(Request $request, TwoFactorAuthenticationInterface $twoFactor, LoginUserInterface $login): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'min:6', 'max:21']]);
        $pending = $request->session()->get(AuthKit::TWO_FACTOR_PENDING);

        // A sign-in waiting on one guard is finished on that guard's page only.
        if (! is_array($pending) || ! isset($pending['guard'], $pending['user_id'])
            || $pending['guard'] !== AuthPreset::guardForCurrentRoute()) {
            return redirect()->route(AuthPreset::routeNameForCurrentRoute('login'));
        }

        $pendingGuard = (string) $pending['guard'];
        $guard = $this->auth->guard($pendingGuard);
        $user = $guard->getProvider()->retrieveById($pending['user_id']);

        if ($user !== null) {
            $this->lockout->assertUnlocked($user, $pendingGuard);
        }

        if ($user === null || ! $this->passesChallenge($twoFactor, $user, $request->string('code')->toString(), $pendingGuard)) {
            if ($user !== null) {
                $this->events->dispatch(new TwoFactorChallengeFailed($user::class, (string) $user->getAuthIdentifier(), $pendingGuard));
                $this->refuseCode($user, $pendingGuard, $this->coreCountsFailures());
            }

            throw ValidationException::withMessages(['code' => 'The authenticator or recovery code is invalid.']);
        }

        $this->lockout->recordSuccess($user, $pendingGuard);

        // The pending sign-in is spent before the login, so a refusal there cannot be retried with
        // the same code. AuthKit's LoginUser signs in the way every other path does: it refuses a
        // disabled account, regenerates the session and dispatches SessionAuthenticated.
        $request->session()->forget(AuthKit::TWO_FACTOR_PENDING);
        $login->execute($user, $pendingGuard, (bool) ($pending['remember'] ?? false));
        // The flag alone names no guard, so authkit reads the account beside it. Written as keys so
        // an authkit without `AuthKit::markTwoFactorVerified()` still works.
        $request->session()->put('authkit.two_factor_verified', true);
        $request->session()->put('authkit.two_factor_verified_for.' . $pendingGuard, (string) $user->getAuthIdentifier());
        $this->events->dispatch(new TwoFactorChallengeCompleted($user::class, (string) $user->getAuthIdentifier(), $pendingGuard));

        return redirect()->intended(AuthPreset::afterLoginRedirect());
    }

    private function passesChallenge(
        TwoFactorAuthenticationInterface $twoFactor,
        Authenticatable $user,
        string $code,
        string $guard,
    ): bool {
        // A core that counts failures itself also takes the guard to count them on.
        $arguments = [$user, $code];

        if ($this->coreCountsFailures()) {
            $arguments[] = $guard;
        }

        return $twoFactor->verifyChallenge(...$arguments);
    }

    /**
     * Count a refused TOTP or recovery code toward the account's lockout, and turn the configured
     * limit into the same 429 a locked password check answers.
     */
    private function refuseCode(Authenticatable $user, string $guard, bool $counted = false): void
    {
        $retryAfter = $counted
            ? $this->lockout->retryAfter($user, $guard)
            : $this->lockout->recordFailure($user, $guard);

        if ($retryAfter > 0) {
            throw $this->lockout->lockedException($retryAfter);
        }
    }

    /**
     * Whether the installed authkit already counts a wrong challenge or step-up code toward the
     * lockout. From the release that does, `verifyChallenge()` also takes the guard, and counting
     * here as well would lock the account at half the configured limit. Enrolment confirmation is
     * not counted by the core either way.
     */
    private function coreCountsFailures(): bool
    {
        return new ReflectionMethod(TwoFactorAuthenticationInterface::class, 'verifyChallenge')->getNumberOfParameters() > 2;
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
