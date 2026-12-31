<?php

declare(strict_types=1);

uses(Tests\Concerns\UsesPublishedPresetViews::class);
beforeEach(fn () => $this->publishPresetViews());
afterEach(fn () => $this->removePublishedPresetViews());

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Simtabi\Laranail\AuthKit\Services\EmailChange;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

/** Signed in with the password freshly confirmed, as the password.confirm middleware requires. */
function profileBrowser(Tests\TestCase $test, User $user): Tests\TestCase
{
    return $test->withSession(['auth.password_confirmed_at' => time()])->actingAs($user);
}

it(description: 'renders the profile information form for authenticated users', closure: function (): void {
    $user = User::factory()->create([
        'name'  => 'Ada Lovelace',
        'email' => 'ada@example.com',
    ]);

    profileBrowser($this, $user)
        ->get(route('user-profile-information.edit'))
        ->assertOk()
        ->assertViewIs('laranail/authkit-preset::blade.update-profile-information')
        ->assertSee(route('dashboard'))
        ->assertSee('Ada Lovelace')
        ->assertSee('ada@example.com');
});

it(description: 'updates profile information through the web route', closure: function (): void {
    $user = User::factory()->create(['email' => 'original@example.com']);

    Notification::fake();

    profileBrowser($this, $user)
        ->put(uri: route('user-profile-information.update'), data: [
            'name'  => 'Grace Hopper',
            'email' => 'grace@example.com',
        ])
        ->assertRedirect();

    expect($user->fresh()->only(['name', 'email']))->toBe([
        'name'  => 'Grace Hopper',
        'email' => 'original@example.com',
    ]);
    expect(app(EmailChange::class)->pending($user)['email'])->toBe('grace@example.com');
});

it(description: 'returns profile validation errors in the Fortify error bag', closure: function (): void {
    $user = User::factory()->create(['email' => 'original@example.com']);

    User::factory()->create(['email' => 'taken@example.com']);

    profileBrowser($this, $user)
        ->from(route('user-profile-information.edit'))
        ->put(uri: route('user-profile-information.update'), data: [
            'name'  => 'Grace Hopper',
            'email' => 'taken@example.com',
        ])
        ->assertRedirect(route('user-profile-information.edit'))
        ->assertSessionHasErrorsIn(errorBag: 'updateProfileInformation', keys: ['email']);
});

it(description: 'updates profile information through the Sanctum API route', closure: function (): void {
    $user = User::factory()->create(['email' => 'original@example.com']);
    $token = $user->createToken('test-token');

    Notification::fake();

    $this->withToken($token->plainTextToken)
        ->postJson(route('api.user-confirm-password.store'), ['password' => TestCredentials::password('factory')])
        ->assertOk();
    $this->withToken($token->plainTextToken)
        ->putJson(uri: route('api.user-profile-information.update'), data: [
            'name'  => 'Grace Hopper',
            'email' => 'grace@example.com',
        ])
        ->assertOk();

    expect($user->fresh()->only(['name', 'email']))->toBe([
        'name'  => 'Grace Hopper',
        'email' => 'original@example.com',
    ]);
    expect(app(EmailChange::class)->pending($user)['email'])->toBe('grace@example.com');
});

it('requires a fresh password confirmation before showing or changing the profile', function (): void {
    $password = TestCredentials::password('profile');
    $user = User::factory()->create([
        'name'     => 'Original Name',
        'email'    => 'original@example.com',
        'password' => Hash::make($password),
    ]);
    Notification::fake();

    $this->actingAs($user)->get(route('user-profile-information.edit'))
        ->assertRedirect(route('password.confirm'));
    $this->actingAs($user)->put(route('user-profile-information.update'), [
        'name'  => 'Changed Name',
        'email' => 'changed@example.com',
    ])->assertRedirect(route('password.confirm'));
    expect($user->fresh()->name)->toBe('Original Name')
        ->and(app(EmailChange::class)->pending($user))->toBeNull();

    $this->actingAs($user)->from(route('password.confirm'))
        ->post(route('password.confirm.store'), ['password' => TestCredentials::password('wrong')])
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHasErrors('password')
        ->assertSessionMissing('auth.password_confirmed_at');

    $this->actingAs($user)->post(route('password.confirm.store'), ['password' => $password])
        ->assertRedirect()
        ->assertSessionHas('auth.password_confirmed_at');
    $this->put(route('user-profile-information.update'), [
        'name'  => 'Changed Name',
        'email' => 'changed@example.com',
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($user->fresh()->name)->toBe('Changed Name')
        ->and(app(EmailChange::class)->pending($user)['email'])->toBe('changed@example.com');
});
