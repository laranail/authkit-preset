<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Account;

use Illuminate\Http\RedirectResponse;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

/** The account area's front page: the profile, or security where profile editing is off. */
final class HomeController
{
    public function __invoke(): RedirectResponse
    {
        return redirect()->route(AuthPreset::accountRouteOr('account-area.profile', 'account-area.security'));
    }
}
