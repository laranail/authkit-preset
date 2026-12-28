<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;

use RuntimeException;
use Illuminate\Http\Request;
use Laravel\Passkeys\Passkey;
use Illuminate\Http\JsonResponse;
use Laravel\Passkeys\Support\WebAuthn;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\DeletePasskey;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Laravel\Passkeys\Contracts\PasskeyDeletedResponse;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Contracts\PasskeyRegistrationResponse;
use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;
use Laravel\Passkeys\Http\Controllers\PasskeyRegistrationController as BasePasskeyRegistrationController;

/**
 * Passkey management on the active mount: options and registration use the mount guard's user,
 * and deletion refuses a passkey owned by another population even when both ids match.
 */
final class PasskeyRegistrationController extends BasePasskeyRegistrationController
{
    public function __construct(
        private AuthFactory $auth,
        private PasskeyRegistrationResponse $registrationResponse,
        private PasskeyDeletedResponse $deletedResponse,
    ) {}

    /**
     * Get passkey registration options for the authenticated user on this mount.
     */
    public function index(Request $request, GenerateRegistrationOptions $generate): JsonResponse
    {
        $user = $this->auth->guard(AuthPreset::guardForCurrentRoute())->user()
            ?? throw new AuthenticationException;

        $options = $generate($user);

        $serialized = WebAuthn::toJson($options);

        $request->session()->put('passkey.registration_options', $serialized);

        return response()->json([
            'options' => WebAuthn::toBrowserArray($options),
        ]);
    }

    /**
     * Store a new passkey for the authenticated user on this mount.
     */
    public function store(
        PasskeyRegistrationRequest $request,
        StorePasskey $storePasskey,
    ): PasskeyRegistrationResponse {
        $user = $this->auth->guard(AuthPreset::guardForCurrentRoute())->user()
            ?? throw new AuthenticationException;

        $passkey = $storePasskey(
            $user,
            $request->string('name')->toString(),
            $request->credential(),
            $request->registrationOptions(),
        );

        return $this->registrationResponse->withPasskey($passkey);
    }

    /**
     * Delete a passkey for the authenticated user on this mount.
     */
    public function destroy(
        Passkey $passkey,
        DeletePasskey $deletePasskey,
    ): PasskeyDeletedResponse {
        $user = $this->auth->guard(AuthPreset::guardForCurrentRoute())->user()
            ?? throw new AuthenticationException;

        if (! $user instanceof PasskeyUser) {
            throw new RuntimeException('User model must implement the PasskeyUser contract.');
        }

        abort_unless(AuthPreset::passkeyOwnedByUser($passkey, $user), 403);

        $deletePasskey($user, $passkey);

        return $this->deletedResponse;
    }
}
