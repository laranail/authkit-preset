<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use RuntimeException;
use Illuminate\Http\Request;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Illuminate\Contracts\Auth\StatefulGuard;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Simtabi\Laranail\AuthKit\Contracts\LoginUserInterface;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Http\Controllers\PasskeyLoginController as BasePasskeyLoginController;

/**
 * Passkey sign-in on the active mount.
 *
 * Laravel Passkeys signs into `passkeys.guard`, a single application-wide guard. With multiple
 * guard mounts that signed an admin passkey into the primary web population -- and let a web
 * credential whose owner shares an id sign into the admin account. This resolves the guard from
 * the current mount and refuses a credential owned by another guard's model.
 */
final class PasskeyLoginController extends BasePasskeyLoginController
{
    public function __construct(
        private AuthFactory $auth,
        private PasskeyLoginResponse $response,
        private LoginUserInterface $login,
    ) {}

    /**
     * Verify the passkey and log the user in on this mount's guard.
     */
    public function store(
        PasskeyVerificationRequest $request,
        VerifyPasskey $verify,
    ): PasskeyLoginResponse {

        $passkey = $verify(
            $request->credential(),
            $request->verificationOptions(),
        );

        $guardName = AuthPreset::guardForCurrentRoute();

        if (! AuthPreset::passkeyBelongsToGuard($passkey, $guardName)) {
            throw InvalidPasskeyException::make(__('Unable to sign in with this account.'));
        }

        if (! $this->auth->guard($guardName) instanceof StatefulGuard) {
            throw new RuntimeException('Passkeys requires a stateful authentication guard.');
        }

        if (! Passkeys::allowsLogin($request, $passkey)) {
            throw InvalidPasskeyException::make(__('Unable to sign in with this account.'));
        }

        // AuthKit's LoginUser signs in the way every other path does: it refuses a disabled
        // account, regenerates the session and dispatches SessionAuthenticated.
        $this->login->execute($passkey->user, $guardName, $request->remember());
        // A passkey is a second factor by itself, as AuthKit's API treats it.
        AuthKit::markTwoFactorVerified($request->session(), $guardName, $passkey->user);

        return $this->response;
    }

    /**
     * Get passkey login options.
     */
    public function index(Request $request, \Laravel\Passkeys\Actions\GenerateVerificationOptions $generate): \Illuminate\Http\JsonResponse
    {
        $options = $generate();

        $serialized = \Laravel\Passkeys\Support\WebAuthn::toJson($options);

        $request->session()->put('passkey.verification_options', $serialized);

        return response()->json([
            'options' => \Laravel\Passkeys\Support\WebAuthn::toBrowserArray($options),
        ]);
    }
}
