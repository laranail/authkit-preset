<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Auth\PasswordBroker;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Illuminate\Contracts\Auth\PasswordBrokerFactory;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Http\Controllers\AbstractNewPasswordController;

class NewPasswordController extends AbstractNewPasswordController
{
    public function __construct(
        Repository $config,
        private readonly PasswordBrokerFactory $brokers,
        ResetsUserPasswords $resetter,
    ) {
        parent::__construct($config, $brokers, $resetter);
    }

    public function create(Request $request): View
    {
        return view(AuthPreset::view('reset-password'), [
            'request' => $request,
        ]);
    }

    protected function broker(): PasswordBroker
    {
        $guard = AuthPreset::guardForCurrentRoute();

        // Without this, a mount with no broker would get the default one: another population's.
        abort_unless(AuthPreset::offersPasswordReset($guard), 404);

        return $this->brokers->broker(AuthPreset::passwordBroker($guard));
    }
}
