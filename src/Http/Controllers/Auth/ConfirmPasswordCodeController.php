<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Simtabi\Laranail\AuthKit\Enums\TwoFactorMethod;
use Simtabi\Laranail\AuthKit\Enums\OneTimeCodePurpose;
use Simtabi\Laranail\AuthKit\Actions\SendTwoFactorCode;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Laravel\Fortify\Contracts\PasswordConfirmedResponse;
use Simtabi\Laranail\AuthKit\Contracts\OneTimeCodeLimitsInterface;
use Simtabi\Laranail\AuthKit\Exceptions\OneTimeCodeDeliveryException;
use Simtabi\Laranail\AuthKit\Contracts\PasswordConfirmationsInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

/**
 * Confirm the password with an emailed code instead: for an account that has none of its own, as
 * one a provider created, or a holder without it to hand. The code goes to the account's own
 * address, under AuthKit's sending limits, and a wrong one counts against its code budget, not its
 * sign-in lockout. AuthKit's `PasswordConfirmationsInterface` records the same session proof a
 * password would, so `password.confirm` is satisfied either way.
 */
final class ConfirmPasswordCodeController
{
    use ResolvesAuthenticatedUser;

    public function send(Request $request, SendTwoFactorCode $sender, OneTimeCodeLimitsInterface $limits): RedirectResponse
    {
        $user = $this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute());

        try {
            $limits->assertCanSend($user, OneTimeCodePurpose::PasswordConfirmation);
            $hint = $sender->execute($user, TwoFactorMethod::EMAIL, OneTimeCodePurpose::PasswordConfirmation);
        } catch (TooManyRequestsHttpException|OneTimeCodeDeliveryException $exception) {
            // On the page rather than an error page: the holder is mid-way through a form.
            return back()->withErrors(['code' => $exception->getMessage()]);
        }

        $limits->recordSend($user, OneTimeCodePurpose::PasswordConfirmation);

        return back()->with(['status' => 'confirm-code-sent', 'destination_hint' => $hint]);
    }

    public function store(Request $request, PasswordConfirmationsInterface $confirmations, PasswordConfirmedResponse $confirmed): PasswordConfirmedResponse
    {
        $input = $request->validate(['code' => ['required', 'string', 'max:64']]);

        $confirmations->confirmWithCode($request, $this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute()), $input['code']);

        return $confirmed;
    }
}
