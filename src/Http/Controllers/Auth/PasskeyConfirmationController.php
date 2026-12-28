<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use RuntimeException;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Laravel\Passkeys\Support\WebAuthn;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\Store as SessionStore;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Laravel\Passkeys\Exceptions\InvalidPasskeyException;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Contracts\PasskeyConfirmationResponse;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns\ResolvesAuthenticatedUser;
use Laravel\Passkeys\Http\Controllers\PasskeyConfirmationController as BasePasskeyConfirmationController;

/**
 * Passkey confirmation on the active mount: resolves the guard from the mount and only accepts a
 * credential owned by that guard's authenticated user.
 */
final class PasskeyConfirmationController extends BasePasskeyConfirmationController
{
    use ResolvesAuthenticatedUser;

    public function __construct(
        private AuthFactory $auth,
        private PasskeyConfirmationResponse $response,
    ) {}

    /**
     * Get passkey confirmation options for the authenticated user on this mount.
     */
    public function index(Request $request, GenerateVerificationOptions $generate): JsonResponse
    {
        $user = $this->auth->guard(AuthPreset::guardForCurrentRoute())->user()
            ?? throw new AuthenticationException;

        if (! $user instanceof PasskeyUser) {
            throw new RuntimeException('User model must implement the PasskeyUser contract.');
        }

        $options = $generate($user);

        $serialized = WebAuthn::toJson($options);

        $request->session()->put('passkey.verification_options', $serialized);

        return response()->json([
            'options' => WebAuthn::toBrowserArray($options),
        ]);
    }

    /**
     * Confirm the user's password via passkey verification.
     */
    public function store(
        PasskeyVerificationRequest $request,
        VerifyPasskey $verify,
    ): PasskeyConfirmationResponse {
        $guardName = AuthPreset::guardForCurrentRoute();
        $user = $this->auth->guard($guardName)->user()
            ?? throw new AuthenticationException;

        if (! $user instanceof PasskeyUser) {
            throw new RuntimeException('User model must implement the PasskeyUser contract.');
        }

        $passkey = $verify(
            $request->credential(),
            $request->verificationOptions(),
            $user,
        );

        if (! AuthPreset::passkeyOwnedByUser($passkey, $user)) {
            throw InvalidPasskeyException::make(__('Passkey not recognized. It may have been removed from your account.'));
        }

        /** @var SessionStore $session */
        $session = $request->session();

        $session->passwordConfirmed();

        return $this->response;
    }
}
