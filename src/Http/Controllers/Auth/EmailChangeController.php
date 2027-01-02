<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\EmailChangeInterface;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

final class EmailChangeController
{
    use ResolvesAuthenticatedUser;

    public function show(Request $request, EmailChangeInterface $changes): Response
    {
        // A GET only displays confirmation. Mail scanners cannot consume the proof.
        $token = $request->query('token');
        $pending = $changes->pending($this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute()));

        return response()->view(AuthPreset::view('verify-email-change'), [
            'pending' => $pending,
            'token'   => is_string($token) && strlen($token) === 64 ? $token : null,
        ])->header('Referrer-Policy', 'no-referrer');
    }

    public function confirm(Request $request, EmailChangeInterface $changes): RedirectResponse
    {
        try {
            $input = $request->validate(['token' => ['required', 'string', 'size:64']]);
            $changes->confirm($this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute()), $input['token']);
        } catch (ValidationException $exception) {
            // Do not flash the proof or redirect to a confirmation URL that requires query input.
            return redirect()->route(AuthPreset::accountRouteOr('account-area.email', 'user-profile-information.edit'))
                ->withErrors($exception->validator, 'emailChange');
        }

        return redirect()->route(AuthPreset::accountRouteOr('account-area.email', 'user-profile-information.edit'))
            ->with('status', 'email-changed');
    }

    public function resend(Request $request, EmailChangeInterface $changes): RedirectResponse
    {
        $user = $this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute());
        $pending = $changes->pending($user);
        if ($pending === null) {
            return redirect()->route(AuthPreset::accountRouteOr('account-area.email', 'user-profile-information.edit'))
                ->withErrors(['email' => __('laranail/authkit::messages.email_change_invalid')], 'emailChange');
        }
        try {
            $changes->request($user, $pending['email']);
        } catch (ValidationException $exception) {
            return redirect()->route(AuthPreset::accountRouteOr('account-area.email', 'user-profile-information.edit'))
                ->withErrors($exception->validator, 'emailChange');
        }

        return redirect()->route(AuthPreset::accountRouteOr('account-area.email', 'user-profile-information.edit'))
            ->with('status', 'email-change-sent');
    }

    public function destroy(Request $request, EmailChangeInterface $changes): RedirectResponse
    {
        $changes->cancel($this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute()));

        return redirect()->route(AuthPreset::accountRouteOr('account-area.email', 'user-profile-information.edit'))
            ->with('status', 'email-change-cancelled');
    }
}
