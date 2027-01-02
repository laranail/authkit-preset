<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Account;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Contracts\Events\Dispatcher;
use Simtabi\Laranail\AuthKit\Events\ProfileUpdated;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

final class ProfileController
{
    use ResolvesAuthenticatedUser;

    public function edit(Request $request): View
    {
        $guard = AuthPreset::guardForCurrentRoute();

        return view(AuthPreset::view('account-profile'), [
            'user'    => $this->authenticatedUserModel($request, $guard),
            'columns' => AuthPreset::accountArea($guard)['names'] ?? ['name'],
        ]);
    }

    public function update(Request $request, UpdatesUserProfileInformation $updater, Dispatcher $events): RedirectResponse
    {
        $guard = AuthPreset::guardForCurrentRoute();
        $user = $this->authenticatedUserModel($request, $guard);
        $columns = AuthPreset::accountArea($guard)['names'] ?? ['name'];
        $rules = [];

        foreach ($columns as $column) {
            $rules[$column] = ['required', 'string', 'max:255'];
        }

        $input = $request->validateWithBag('updateProfileInformation', $rules);

        if ($columns === ['name']) {
            // The application's own profile action, handed the address it already has, so this
            // page changes the name and nothing else.
            // @phpstan-ignore argument.type (Fortify's docblock names Foundation's User; the action takes any Eloquent account)
            $updater->update($user, ['name' => $input['name'], 'email' => $user->getAttribute('email')]);
        } else {
            // Fortify's action writes `name`, which these accounts do not have.
            $user->forceFill($input)->save();
            $events->dispatch(new ProfileUpdated($user::class, (string) $user->getAuthIdentifier()));
        }

        return redirect()->route(AuthPreset::routeNameForCurrentRoute('account-area.profile'))->with('status', 'profile-saved');
    }
}
