<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Http\Controllers\AbstractLogoutController;

class LogoutController extends AbstractLogoutController
{
    protected function guard(): string
    {
        return AuthPreset::guardForCurrentRoute();
    }
}
