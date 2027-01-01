<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Account;

use Illuminate\View\View;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\EmailChangeInterface;
use Simtabi\Laranail\AuthKit\Http\Requests\UpdateProfileInformationRequest;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

/**
 * Asks for a new address. The current one stays until the new one is proved, through AuthKit's
 * email change, whose resend, cancel and confirm steps EmailChangeController handles.
 */
final class EmailController
{
    use ResolvesAuthenticatedUser;

    public function edit(Request $request, EmailChangeInterface $changes): View
    {
        $user = $this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute());

        return view(AuthPreset::view('account-email'), [
            'user'               => $user,
            'pendingEmailChange' => $changes->pending($user),
        ]);
    }

    public function update(Request $request, EmailChangeInterface $changes): RedirectResponse
    {
        $user = $this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute());
        $request->merge(['email' => Str::lower(trim($request->string('email')->toString()))]);

        $input = $request->validateWithBag('updateProfileInformation', [
            'email' => UpdateProfileInformationRequest::rulesFor($user->getTable(), $user->getKey())['email'],
        ]);

        try {
            $changes->request($user, $input['email']);
        } catch (ValidationException $exception) {
            throw $exception->errorBag('updateProfileInformation');
        }

        return redirect()->route(AuthPreset::routeNameForCurrentRoute('account-area.email'))->with('status', 'email-change-sent');
    }
}
