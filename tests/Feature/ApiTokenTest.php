<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Workbench\App\Models\User;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

it(description: 'returns a token on API login', closure: function (): void {
    $password = Str::random(length: 16);

    User::factory()->create(attributes: [
        'email'    => 'ada@example.com',
        'password' => bcrypt(value: $password),
    ]);

    $response = $this->postJson(uri: route(name: 'api.login'), data: [
        'email'    => 'ada@example.com',
        'password' => $password,
    ]);

    $response->assertOk()
        ->assertJsonPath(path: 'status', expect: 'success')
        ->assertJsonStructure(structure: ['status', 'data' => ['token', 'user']]);
});

it(description: 'returns 422 on API login with wrong credentials', closure: function (): void {
    expect(TestCredentials::password('wrong'))->not->toBe(TestCredentials::password('correct'));

    User::factory()->create(attributes: [
        'email'    => 'ada@example.com',
        'password' => bcrypt(value: TestCredentials::password('correct')),
    ]);

    $response = $this->postJson(uri: route(name: 'api.login'), data: [
        'email'    => 'ada@example.com',
        'password' => TestCredentials::password('wrong'),
    ]);

    $response->assertStatus(status: 422)
        ->assertJsonPath(path: 'status', expect: 'failed')
        ->assertJsonPath(path: 'data.message', expect: 'Invalid credentials.');
});

it(description: 'returns a token on API registration', closure: function (): void {
    // 16 characters: authkit's NIST default refuses fewer than 15 while a password can be the
    // only factor.
    $password = Str::password(length: 16);

    $response = $this->postJson(uri: route(name: 'api.register'), data: [
        'name'                  => 'Ada Lovelace',
        'email'                 => 'ada@example.com',
        'password'              => $password,
        'password_confirmation' => $password,
    ]);

    $response->assertStatus(status: 201)
        ->assertJsonPath(path: 'status', expect: 'success')
        ->assertJsonStructure(structure: ['status', 'data' => ['token', 'user']]);
});

it(description: 'revokes the token on API logout', closure: function (): void {
    $user = User::factory()->create();
    $token = $user->createToken('test-token');

    $response = $this->withToken(token: $token->plainTextToken)
        ->postJson(uri: route(name: 'api.logout'));

    $response->assertOk()
        ->assertJsonPath(path: 'status', expect: 'success')
        ->assertJsonPath(path: 'data.message', expect: 'Logged out successfully.');

    expect(value: $user->fresh()->tokens)->toHaveCount(count: 0);
});
