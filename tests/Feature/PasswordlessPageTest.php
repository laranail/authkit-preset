<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Notification;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\AuthKit\Support\PasswordlessVerification;
use Simtabi\Laranail\AuthKit\Contracts\VerifyPasswordlessCodeInterface;

trait PasswordlessEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('laranail.authkit.passwordless.enabled', true);
        $app['config']->set('laranail.authkit-preset.features', [
            ...$app['config']->get('laranail.authkit-preset.features'),
            'two-factor-authentication',
        ]);
    }
}

uses(PasswordlessEnvironment::class);

beforeEach(function (): void {
    Notification::fake();
    $this->user = User::query()->create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => TestCredentials::password()]);
});

/** Stands in for the code check, which AuthKit's own suite covers. */
function acceptTheCode(User $user, bool $secondFactor): void
{
    app()->instance(VerifyPasswordlessCodeInterface::class, new class($user, $secondFactor) implements VerifyPasswordlessCodeInterface
    {
        public function __construct(private User $user, private bool $secondFactor) {}

        public function verify(string $challengeToken, string $code): PasswordlessVerification
        {
            return new PasswordlessVerification($this->user, 'web', $this->secondFactor);
        }
    });
}

it('offers a code on the sign-in page', function (): void {
    $this->get('/auth/login')->assertOk()->assertSee('/auth/login/code', false);
});

it('answers an unknown address as it answers a known one', function (string $email): void {
    $this->post('/auth/login/code', ['email' => $email])->assertRedirect('/auth/login/code/verify');
    $this->get('/auth/login/code/verify')->assertOk();
})->with(['ada@example.com', 'nobody@example.com']);

it('signs in on a right code', function (): void {
    $this->post('/auth/login/code', ['email' => 'ada@example.com']);
    acceptTheCode($this->user, secondFactor: false);

    $this->post('/auth/login/code/verify', ['code' => '123456'])->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($this->user);
});

it('still asks for the second factor', function (): void {
    $this->post('/auth/login/code', ['email' => 'ada@example.com']);
    acceptTheCode($this->user, secondFactor: true);

    $this->post('/auth/login/code/verify', ['code' => '123456'])
        ->assertRedirect('/auth/two-factor/challenge')
        ->assertSessionHas(AuthKit::TWO_FACTOR_PENDING);

    $this->assertGuest();
});

it('refuses a wrong code', function (): void {
    $this->post('/auth/login/code', ['email' => 'ada@example.com']);

    $this->post('/auth/login/code/verify', ['code' => 'nope'])->assertSessionHasErrors('code');

    $this->assertGuest();
});

it('has no code form before a code was asked for', function (): void {
    $this->get('/auth/login/code/verify')->assertRedirect('/auth/login/code');
});
