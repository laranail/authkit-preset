<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;

class PasskeysController
{
    use ResolvesAuthenticatedUser;

    public function index(Request $request): View
    {
        return view(AuthPreset::view('passkeys'), [
            // getAttribute() is what `->passkeys` resolves through (Model::__get delegates to it), so
            // this is the same relation read, written in a form the analyser can follow.
            'passkeys' => $this->authenticatedUserModel($request, AuthPreset::guardForCurrentRoute())->getAttribute('passkeys'),
        ]);
    }
}
