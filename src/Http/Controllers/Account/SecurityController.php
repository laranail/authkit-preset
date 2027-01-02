<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Account;

use Illuminate\View\View;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

/** Links to the ways of signing in that are on. */
final class SecurityController
{
    public function __invoke(): View
    {
        return view(AuthPreset::view('account-security'));
    }
}
