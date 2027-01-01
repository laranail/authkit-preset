<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\View\View;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Http\Controllers\AbstractPasswordResetLinkController;

class PasswordResetLinkController extends AbstractPasswordResetLinkController
{
    public function __construct(Repository $config, private readonly PasswordBrokerFactory $brokers)
    {
        parent::__construct($config, $brokers);
    }

    public function create(): View
    {
        return view(AuthPreset::view('forgot-password'));
    }

    protected function broker(): PasswordBroker
    {
        $guard = AuthPreset::guardForCurrentRoute();

        // Without this, a mount with no broker would get the default one: another population's.
        abort_unless(AuthPreset::offersPasswordReset($guard), 404);

        return $this->brokers->broker(AuthPreset::passwordBroker($guard));
    }
}
