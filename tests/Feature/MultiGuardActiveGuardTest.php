<?php

declare(strict_types=1);

use CBOR\MapObject;
use CBOR\ByteStringObject;
use CBOR\TextStringObject;
use Laravel\Passkeys\Passkey;
use Workbench\App\Models\User;
use Workbench\App\Models\Admin;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Hash;
use Laravel\Passkeys\Support\WebAuthn;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

trait MultiGuardAdminEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.admins', [
            'driver' => 'eloquent',
            'model'  => Admin::class,
        ]);
        $app['config']->set('auth.guards.admin', [
            'driver'   => 'session',
            'provider' => 'admins',
        ]);
        $app['config']->set('laranail.authkit-preset.guards', [
            'admin' => ['prefix' => 'admin/auth', 'name' => 'admin.', 'registration' => true],
        ]);
        $app['config']->set('laranail.authkit.passwords.check_breached', false);
    }
}

uses(MultiGuardAdminEnvironment::class);

beforeEach(function (): void {
    // The tests rely on the two populations having overlapping ids. SQLite restarts its counter
    // when a test's transaction rolls back; MySQL and PostgreSQL do not.
    User::creating(function (User $user): void {
        $user->id ??= (int) User::query()->max('id') + 1;
    });
    Admin::creating(function (Admin $admin): void {
        $admin->id ??= (int) Admin::query()->max('id') + 1;
    });
});

function multiGuardSignedInOn(object $test, string $guard, User $user): object
{
    return $test->withSession([
        'login_' . $guard . '_' . sha1(SessionGuard::class) => $user->getAuthIdentifier(),
    ]);
}

function multiGuardAdmin(array $attributes = []): Admin
{
    return Admin::query()->create([
        'name'     => $attributes['name'] ?? 'Admin User',
        'email'    => $attributes['email'] ?? 'admin@example.test',
        'password' => $attributes['password'] ?? Hash::make(TestCredentials::password('admin')),
        ...$attributes,
    ]);
}

function multiGuardAssertionPayload(): array
{
    $rawId = random_bytes(16);

    return [
        'id'       => ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded($rawId),
        'rawId'    => ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded($rawId),
        'type'     => 'public-key',
        'response' => [
            'clientDataJSON' => ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded((string) json_encode([
                'type'      => 'webauthn.get',
                'challenge' => ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded(random_bytes(16)),
                'origin'    => (string) config('app.url'),
            ])),
            'authenticatorData' => ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded(
                str_repeat("\0", 32) . "\0" . str_repeat("\0", 4),
            ),
            'signature' => ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded(random_bytes(16)),
        ],
    ];
}

function multiGuardAttestationPayload(): array
{
    $rawId = random_bytes(16);
    $authData = str_repeat("\0", 32) . "\0" . str_repeat("\0", 4);
    $attestationObject = (string) MapObject::create()
        ->add(TextStringObject::create('fmt'), TextStringObject::create('none'))
        ->add(TextStringObject::create('attStmt'), MapObject::create())
        ->add(TextStringObject::create('authData'), ByteStringObject::create($authData));

    return [
        'id'       => ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded($rawId),
        'rawId'    => ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded($rawId),
        'type'     => 'public-key',
        'response' => [
            'clientDataJSON' => ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded((string) json_encode([
                'type'      => 'webauthn.create',
                'challenge' => ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded(random_bytes(16)),
                'origin'    => (string) config('app.url'),
            ])),
            'attestationObject' => ParagonIE\ConstantTime\Base64UrlSafe::encodeUnpadded($attestationObject),
        ],
    ];
}

it('confirms an admin password against the admin guard and rejects the primary web password', function (): void {
    $sharedEmail = 'shared@example.test';
    $webPassword = TestCredentials::password('web');
    $adminPassword = TestCredentials::password('admin');

    $web = User::factory()->create(['email' => $sharedEmail, 'password' => Hash::make($webPassword)]);
    $admin = multiGuardAdmin(['email' => $sharedEmail, 'password' => Hash::make($adminPassword)]);

    // Overlapping ids in separate populations, with both sessions present in the same browser.
    expect($web->getKey())->toBe($admin->getKey());

    $signedIn = fn (): object => $this->withSession([
        'login_web_' . sha1(SessionGuard::class)   => $web->getAuthIdentifier(),
        'login_admin_' . sha1(SessionGuard::class) => $admin->getAuthIdentifier(),
    ]);

    $signedIn()
        ->from(route('laranail-auth.admin.password.confirm'))
        ->post(route('laranail-auth.admin.password.confirm.store'), ['password' => $webPassword])
        ->assertRedirect(route('laranail-auth.admin.password.confirm'))
        ->assertSessionHasErrors('password')
        ->assertSessionMissing('auth.password_confirmed_at');
});

it('accepts the admin password for admin-mount confirmation and keeps primary confirmation working', function (): void {
    $sharedEmail = 'shared@example.test';
    $webPassword = TestCredentials::password('web');
    $adminPassword = TestCredentials::password('admin');

    $web = User::factory()->create(['email' => $sharedEmail, 'password' => Hash::make($webPassword)]);
    $admin = multiGuardAdmin(['email' => $sharedEmail, 'password' => Hash::make($adminPassword)]);

    $this->withSession([
        'login_web_' . sha1(SessionGuard::class)   => $web->getAuthIdentifier(),
        'login_admin_' . sha1(SessionGuard::class) => $admin->getAuthIdentifier(),
    ])
        ->post(route('laranail-auth.admin.password.confirm.store'), ['password' => $adminPassword])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('auth.password_confirmed_at');

    $this->withSession([
        'login_web_' . sha1(SessionGuard::class) => $web->getAuthIdentifier(),
    ])
        ->post(route('password.confirm.store'), ['password' => $webPassword])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('auth.password_confirmed_at');
});

it('clears the admin remembered login cookie when logging out on the admin mount', function (): void {
    $admin = multiGuardAdmin();
    $cookieName = 'remember_admin_' . sha1(SessionGuard::class);

    $response = multiGuardSignedInOn($this, 'admin', $admin)
        ->withCookie($cookieName, $admin->getAuthIdentifier() . '|' . $admin->getRememberToken() . '|' . hash('sha256', 'stale'))
        ->post(route('laranail-auth.admin.logout'));

    $response->assertRedirect(route('laranail-auth.admin.login'))
        ->assertCookieExpired($cookieName);
    $this->assertGuest('admin');
});

it('registers a new admin on the admin guard and in the admin population', function (): void {
    $web = User::factory()->create(['email' => 'customer@example.test']);
    $password = TestCredentials::password('register');

    $response = $this->post(route('laranail-auth.admin.register.store'), [
        'name'                  => 'New Admin',
        'email'                 => 'new-admin@example.test',
        'password'              => $password,
        'password_confirmation' => $password,
    ]);

    $response->assertRedirect(route('laranail-auth.admin.dashboard'))->assertSessionHasNoErrors();

    $admin = Admin::query()->where('email', 'new-admin@example.test')->first();

    expect($admin)->not->toBeNull()
        ->and($admin->getKey())->toBe($web->getKey())
        ->and(Hash::check($password, $admin->password))->toBeTrue()
        ->and(User::query()->where('email', 'new-admin@example.test')->exists())->toBeFalse();

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');
});

it('keeps primary registration on the web guard and user population', function (): void {
    $password = TestCredentials::password('register');

    $this->post(route('register.store'), [
        'name'                  => 'New Customer',
        'email'                 => 'new-customer@example.test',
        'password'              => $password,
        'password_confirmation' => $password,
    ])->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();

    $user = User::query()->where('email', 'new-customer@example.test')->first();

    expect($user)->not->toBeNull()
        ->and(Admin::query()->where('email', 'new-customer@example.test')->exists())->toBeFalse();

    $this->assertAuthenticatedAs($user, 'web');
    $this->assertGuest('admin');
});

it('logs a passkey into the admin guard only when the credential belongs to the admin population', function (): void {
    $admin = multiGuardAdmin();
    $web = User::factory()->create();
    expect($web->getKey())->toBe($admin->getKey());

    $adminPasskey = $admin->passkeys()->create([
        'name'          => 'Admin Key',
        'credential_id' => 'admin-credential',
        'credential'    => ['public-key' => 'admin'],
    ]);

    $options = app(Laravel\Passkeys\Actions\GenerateVerificationOptions::class)();
    $serialized = WebAuthn::toJson($options);

    $verify = Mockery::mock(VerifyPasskey::class);
    $verify->shouldReceive('__invoke')->once()->andReturn($adminPasskey);
    $this->app->instance(VerifyPasskey::class, $verify);

    $this->withSession(['passkey.verification_options' => $serialized])
        ->postJson(route('laranail-auth.admin.passkey.login'), ['credential' => multiGuardAssertionPayload()])
        ->assertOk()
        ->assertJson(['redirect' => route('laranail-auth.admin.dashboard')]);

    $this->assertAuthenticatedAs($admin, 'admin');
    $this->assertGuest('web');
});

it('refuses a primary-population passkey on the admin login mount even with an overlapping id', function (): void {
    $admin = multiGuardAdmin();
    $web = User::factory()->create();
    expect($web->getKey())->toBe($admin->getKey());

    $webPasskey = $web->passkeys()->create([
        'name'          => 'Web Key',
        'credential_id' => 'web-credential',
        'credential'    => ['public-key' => 'web'],
    ]);

    $options = app(Laravel\Passkeys\Actions\GenerateVerificationOptions::class)();
    $serialized = WebAuthn::toJson($options);

    $verify = Mockery::mock(VerifyPasskey::class);
    $verify->shouldReceive('__invoke')->once()->andReturn($webPasskey);
    $this->app->instance(VerifyPasskey::class, $verify);

    $this->withSession(['passkey.verification_options' => $serialized])
        ->postJson(route('laranail-auth.admin.passkey.login'), ['credential' => multiGuardAssertionPayload()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('credential');

    $this->assertGuest('admin');
    $this->assertGuest('web');
});

it('registers passkeys for the admin mount user and scopes management to that population', function (): void {
    $admin = multiGuardAdmin(['email' => 'admin@example.test']);
    $web = User::factory()->create();
    expect($web->getKey())->toBe($admin->getKey());

    $webPasskey = $web->passkeys()->create([
        'name'          => 'Web Key',
        'credential_id' => 'web-credential',
        'credential'    => ['public-key' => 'web'],
    ]);
    $adminPasskey = $admin->passkeys()->create([
        'name'          => 'Admin Key',
        'credential_id' => 'admin-credential',
        'credential'    => ['public-key' => 'admin'],
    ]);

    $confirmed = [
        'login_admin_' . sha1(SessionGuard::class) => $admin->getAuthIdentifier(),
        'auth.password_confirmed_at'               => $at = time(),
        // Stamped, as the admin mount's own confirmation page leaves it.
        'laranail-authkit-preset.password_confirmation' => ['guard' => 'admin', 'id' => (string) $admin->getKey(), 'at' => $at],
    ];

    $this->withSession($confirmed)
        ->get(route('laranail-auth.admin.user-passkeys.index'))
        ->assertOk()
        ->assertSee('Admin Key')
        ->assertDontSee('Web Key')
        ->assertSee(route('laranail-auth.admin.passkey.store'), escape: false)
        ->assertSee(route('laranail-auth.admin.passkey.destroy', ['passkey' => '__PASSKEY__']), escape: false);

    $registrationOptions = app(GenerateRegistrationOptions::class)($admin);
    $serializedOptions = WebAuthn::toJson($registrationOptions);

    $store = Mockery::mock(StorePasskey::class);
    $store->shouldReceive('__invoke')
        ->once()
        ->withArgs(fn ($user, string $name): bool => $user instanceof Admin && $user->is($admin) && $name === 'New Admin Key')
        ->andReturn($adminPasskey);
    $this->app->instance(StorePasskey::class, $store);

    $this->withSession([
        ...$confirmed,
        'passkey.registration_options' => $serializedOptions,
    ])
        ->postJson(route('laranail-auth.admin.passkey.store'), [
            'name'       => 'New Admin Key',
            'credential' => multiGuardAttestationPayload(),
        ])
        ->assertOk()
        ->assertJsonPath('status', 'passkey-registered');

    // A credential from the web population sharing the admin id must not be deletable on the admin mount.
    $this->withSession($confirmed)
        ->deleteJson(route('laranail-auth.admin.passkey.destroy', ['passkey' => $webPasskey]))
        ->assertForbidden();
    expect(Passkey::query()->whereKey($webPasskey->getKey())->exists())->toBeTrue();

    $this->withSession($confirmed)
        ->deleteJson(route('laranail-auth.admin.passkey.destroy', ['passkey' => $adminPasskey]))
        ->assertOk();
    expect(Passkey::query()->whereKey($adminPasskey->getKey())->exists())->toBeFalse();
});

it('confirms a passkey only when it belongs to the admin-mount user', function (): void {
    $admin = multiGuardAdmin();
    $web = User::factory()->create();
    expect($web->getKey())->toBe($admin->getKey());

    $webPasskey = $web->passkeys()->create([
        'name'          => 'Web Key',
        'credential_id' => 'web-credential',
        'credential'    => ['public-key' => 'web'],
    ]);
    $adminPasskey = $admin->passkeys()->create([
        'name'          => 'Admin Key',
        'credential_id' => 'admin-credential',
        'credential'    => ['public-key' => 'admin'],
    ]);

    $options = app(Laravel\Passkeys\Actions\GenerateVerificationOptions::class)($admin);
    $serialized = WebAuthn::toJson($options);

    $verify = Mockery::mock(VerifyPasskey::class);
    $verify->shouldReceive('__invoke')->once()->andReturn($webPasskey);
    $this->app->instance(VerifyPasskey::class, $verify);

    multiGuardSignedInOn($this, 'admin', $admin)
        ->withSession(['passkey.verification_options' => $serialized])
        ->postJson(route('laranail-auth.admin.passkey.confirm'), ['credential' => multiGuardAssertionPayload()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('credential')
        ->assertSessionMissing('auth.password_confirmed_at');
    $this->assertAuthenticatedAs($admin, 'admin');

    $verify = Mockery::mock(VerifyPasskey::class);
    $verify->shouldReceive('__invoke')->once()->andReturn($adminPasskey);
    $this->app->instance(VerifyPasskey::class, $verify);

    multiGuardSignedInOn($this, 'admin', $admin)
        ->withSession(['passkey.verification_options' => $serialized])
        ->postJson(route('laranail-auth.admin.passkey.confirm'), ['credential' => multiGuardAssertionPayload()])
        ->assertOk()
        ->assertJsonStructure(['redirect'])
        ->assertSessionHas('auth.password_confirmed_at');
    $this->assertAuthenticatedAs($admin, 'admin');
});

it('does not let a primary-mount confirmation satisfy the admin mount', function (): void {
    $webPassword = TestCredentials::password('web');
    $web = User::factory()->create(['password' => Hash::make($webPassword)]);
    $admin = multiGuardAdmin();

    $this->withSession([
        'login_web_' . sha1(SessionGuard::class)   => $web->getAuthIdentifier(),
        'login_admin_' . sha1(SessionGuard::class) => $admin->getAuthIdentifier(),
    ]);

    $this->post(route('password.confirm.store'), ['password' => $webPassword])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('auth.password_confirmed_at');

    $this->get(route('laranail-auth.admin.user-profile-information.edit'))
        ->assertRedirect(route('laranail-auth.admin.password.confirm'));
});

it('lets an admin-mount confirmation satisfy the admin mount and not the primary one', function (): void {
    $adminPassword = TestCredentials::password('admin');
    $web = User::factory()->create();
    $admin = multiGuardAdmin(['password' => Hash::make($adminPassword)]);

    $this->withSession([
        'login_web_' . sha1(SessionGuard::class)   => $web->getAuthIdentifier(),
        'login_admin_' . sha1(SessionGuard::class) => $admin->getAuthIdentifier(),
    ]);

    $this->post(route('laranail-auth.admin.password.confirm.store'), ['password' => $adminPassword])
        ->assertSessionHasNoErrors();

    $this->get(route('laranail-auth.admin.user-profile-information.edit'))->assertOk();
    $this->get(route('user-profile-information.edit'))->assertRedirect(route('password.confirm'));
});

it('does not carry a confirmation to another account on the same mount', function (): void {
    $password = TestCredentials::password('admin');
    $first = multiGuardAdmin(['password' => Hash::make($password)]);
    $second = multiGuardAdmin(['email' => 'second@example.test']);
    $key = 'login_admin_' . sha1(SessionGuard::class);

    $this->withSession([$key => $first->getAuthIdentifier()])
        ->post(route('laranail-auth.admin.password.confirm.store'), ['password' => $password])
        ->assertSessionHasNoErrors();

    // Carry the confirmation and its stamp, and nothing else, to the second account. A later
    // authkit signs a second account out of a shared session before the confirmation is read.
    $confirmation = [
        'auth.password_confirmed_at'                    => session('auth.password_confirmed_at'),
        'laranail-authkit-preset.password_confirmation' => session('laranail-authkit-preset.password_confirmation'),
    ];
    expect($confirmation)->each->not->toBeNull();

    $this->flushSession();
    $this->app['auth']->forgetGuards();

    $this->withSession([$key => $second->getAuthIdentifier(), ...$confirmation])
        ->get(route('laranail-auth.admin.user-profile-information.edit'))
        ->assertRedirect(route('laranail-auth.admin.password.confirm'));
});

it('refuses an admin passkey on the primary mount when the admin model extends the user model', function (): void {
    $admin = multiGuardAdmin();
    $web = User::factory()->create();
    expect($admin)->toBeInstanceOf(User::class)
        ->and($web->getKey())->toBe($admin->getKey());

    $adminPasskey = $admin->passkeys()->create([
        'name'          => 'Admin Key',
        'credential_id' => 'admin-credential',
        'credential'    => ['public-key' => 'admin'],
    ]);

    $options = app(Laravel\Passkeys\Actions\GenerateVerificationOptions::class)();

    $verify = Mockery::mock(VerifyPasskey::class);
    $verify->shouldReceive('__invoke')->once()->andReturn($adminPasskey);
    $this->app->instance(VerifyPasskey::class, $verify);

    $this->withSession(['passkey.verification_options' => WebAuthn::toJson($options)])
        ->postJson(route('passkey.login'), ['credential' => multiGuardAssertionPayload()])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('credential');

    $this->assertGuest('web');
    $this->assertGuest('admin');
});
