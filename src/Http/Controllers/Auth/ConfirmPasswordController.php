<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\Http\Request;
use Illuminate\Contracts\Auth\StatefulGuard;
use Laravel\Fortify\Actions\ConfirmPassword;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse;
use Simtabi\Laranail\AuthKit\Contracts\AccountLockoutInterface;
use Laravel\Fortify\Contracts\FailedPasswordConfirmationResponse;
use Laravel\Fortify\Http\Controllers\ConfirmablePasswordController;

/**
 * Fortify's browser password confirmation, with AuthKit's account-lockout accounting.
 *
 * A wrong current password here is a credential guess, just as it is on sign-in. Fortify's stock
 * controller validates the password without recording the failure, so a stolen session could try
 * passwords indefinitely without advancing the account's lockout counter. This keeps Fortify's
 * confirmation action (including an application's custom callback and AuthKit's Unicode
 * normalisation) and responses, but refuses a locked account and counts each wrong password.
 */
final class ConfirmPasswordController extends ConfirmablePasswordController
{
    public function __construct(
        StatefulGuard $guard,
        private ConfirmPassword $confirmAction,
        private PasswordConfirmedResponse $confirmed,
        private FailedPasswordConfirmationResponse $failed,
        private AccountLockoutInterface $lockout,
    ) {
        parent::__construct($guard);
    }

    public function store(Request $request)
    {
        $request->validate([
            'password' => 'nullable|string',
        ]);

        $user = $request->user();
        $guard = AuthPreset::guardForCurrentRoute();

        if ($user instanceof Authenticatable) {
            $this->lockout->assertUnlocked($user, $guard);
        }

        $confirmed = ($this->confirmAction)($this->guard, $user, $request->input('password'));

        if ($confirmed) {
            if ($user instanceof Authenticatable) {
                $this->lockout->recordSuccess($user, $guard);
            }

            $request->session()->put('auth.password_confirmed_at', now()->getTimestamp());

            return $this->confirmed;
        }

        if ($user instanceof Authenticatable) {
            $retryAfter = $this->lockout->recordFailure($user, $guard);

            if ($retryAfter > 0) {
                throw $this->lockout->lockedException($retryAfter);
            }
        }

        return $this->failed;
    }
}
