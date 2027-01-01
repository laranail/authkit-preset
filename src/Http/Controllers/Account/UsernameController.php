<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Account;

use Illuminate\View\View;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Preset\Services\ChangeUsername;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

/** Behind a fresh password confirmation: a username can be what signs the account in. */
final class UsernameController
{
    use ResolvesAuthenticatedUser;

    public function edit(Request $request): View
    {
        return view(AuthPreset::view('account-username'), [
            'user' => $this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute()),
        ]);
    }

    public function update(Request $request, ChangeUsername $change): RedirectResponse
    {
        $guard = AuthPreset::guardForCurrentRoute();
        $user = $this->authenticatedUserModel($request, $guard);
        $username = Str::lower(trim($request->string('username')->toString()));

        $change->execute($user, $username, AuthPreset::accountArea($guard)['names'] ?? ['name']);

        return redirect()->route(AuthPreset::routeNameForCurrentRoute('account-area.username'))->with('status', 'username-saved');
    }
}
