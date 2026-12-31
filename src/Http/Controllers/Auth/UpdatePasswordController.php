<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Laravel\Fortify\Http\Controllers\PasswordController;
use Simtabi\Laranail\AuthKit\Contracts\AccountLockoutInterface;

class UpdatePasswordController extends PasswordController
{
    public function __construct(private AccountLockoutInterface $lockout) {}

    public function create(Request $request): View
    {
        return view(AuthPreset::view('update-password'), [
            'request' => $request,
        ]);
    }

    public function update(Request $request, UpdatesUserPasswords $updater)
    {
        $user = $request->user();
        $guard = AuthPreset::guardForCurrentRoute();

        if ($user instanceof Authenticatable) {
            $this->lockout->assertUnlocked($user, $guard);
        }

        try {
            $response = parent::update($request, $updater);
        } catch (ValidationException $exception) {
            // Only a wrong current password is a credential guess; a weak replacement password or a
            // mismatched confirmation is a form error and must not count toward a lockout.
            // AuthKit's own action counts it itself, so only a replacement is counted here.
            if (! $updater instanceof \Simtabi\Laranail\AuthKit\Actions\UpdateUserPassword
                && $user instanceof Authenticatable && $request->filled('current_password')
                && array_key_exists('current_password', $exception->errors())) {
                $retryAfter = $this->lockout->recordFailure($user, $guard);

                if ($retryAfter > 0) {
                    throw $this->lockout->lockedException($retryAfter);
                }
            }

            throw $exception;
        }

        if ($user instanceof Authenticatable) {
            $this->lockout->recordSuccess($user, $guard);
        }

        return $response;
    }
}
