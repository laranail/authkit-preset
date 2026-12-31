<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Laravel\Passkeys\Support\WebAuthn;
use ParagonIE\ConstantTime\Base64UrlSafe;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Simtabi\Laranail\AuthKit\Contracts\AccountStatusInterface;

/** A well-formed assertion; the signature is never checked, VerifyPasskey is mocked. */
function disabledAccountAssertion(): array
{
    $encode = static fn (string $bytes): string => Base64UrlSafe::encodeUnpadded($bytes);
    $rawId = $encode(random_bytes(16));

    return [
        'id'       => $rawId,
        'rawId'    => $rawId,
        'type'     => 'public-key',
        'response' => [
            'clientDataJSON' => $encode((string) json_encode([
                'type'      => 'webauthn.get',
                'challenge' => $encode(random_bytes(16)),
                'origin'    => (string) config('app.url'),
            ])),
            'authenticatorData' => $encode(str_repeat("\0", 32) . "\0" . str_repeat("\0", 4)),
            'signature'         => $encode(random_bytes(16)),
        ],
    ];
}

function signInWithPasskey(object $test, bool $disabled): object
{
    $user = User::factory()->create();
    $passkey = $user->passkeys()->create([
        'name'          => 'Key',
        'credential_id' => 'credential',
        'credential'    => ['public-key' => 'key'],
    ]);

    app()->instance(AccountStatusInterface::class, new class($disabled) implements AccountStatusInterface
    {
        public function __construct(private bool $disabled) {}

        public function canSignIn(Authenticatable $user): bool
        {
            return ! $this->disabled;
        }
    });

    $verify = Mockery::mock(VerifyPasskey::class);
    $verify->shouldReceive('__invoke')->once()->andReturn($passkey);
    app()->instance(VerifyPasskey::class, $verify);

    $options = WebAuthn::toJson(app(GenerateVerificationOptions::class)());

    return $test->withSession(['passkey.verification_options' => $options])
        ->postJson(route('passkey.login'), ['credential' => disabledAccountAssertion()]);
}

it('signs an enabled account in with its passkey', function (): void {
    signInWithPasskey($this, disabled: false)->assertOk();

    $this->assertAuthenticated('web');
});

it('refuses a passkey sign-in to a disabled account', function (): void {
    signInWithPasskey($this, disabled: true)->assertForbidden();

    $this->assertGuest('web');
});
