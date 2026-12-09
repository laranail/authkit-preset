<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\EmailChangeInterface;
use Laravel\Fortify\Http\Controllers\ProfileInformationController;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

class UpdateProfileInformationController extends ProfileInformationController
{
    use ResolvesAuthenticatedUser;

    public function create(Request $request, EmailChangeInterface $changes): View
    {
        return view(AuthPreset::view('update-profile-information'), [
            'request'            => $request,
            'user'               => $request->user(AuthPreset::guardForCurrentRoute()),
            'pendingEmailChange' => $changes->pending($this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute())),
        ]);
    }
}
