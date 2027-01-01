<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Simtabi\Laranail\AuthKit\Support\Signup;
use Simtabi\Laranail\AuthKit\Preset\Features;
use Simtabi\Laranail\AuthKit\Support\Onboarding;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

trait LifecycleEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('laranail.authkit-preset.features', [
            ...$app['config']->get('laranail.authkit-preset.features'),
            Features::accountLifecycle(),
        ]);
    }
}

uses(LifecycleEnvironment::class);

beforeEach(function (): void {
    $this->user = User::query()->create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => TestCredentials::password()]);
    $this->confirmed = ['auth.password_confirmed_at' => time()];
});

it('draws the application\'s sign-up questions', function (): void {
    app(Signup::class)->field('company', ['required'])->field('terms', ['accepted'], 'I accept the terms', 'checkbox', store: false);

    $this->get('/auth/register')->assertOk()->assertSee('name="company"', false)->assertSee('I accept the terms');
});

it('saves a step\'s declared fields and moves on', function (): void {
    Schema::table('users', fn (Blueprint $table) => $table->string('phone')->nullable());
    app(Onboarding::class)->step('contact')
        ->completedWhen(fn (User $user) => $user->getAttribute('phone') !== null)
        ->field('phone', ['required', 'string', 'max:30'])
        ->save(fn (User $user, array $data) => $user->forceFill($data)->save());

    $this->actingAs($this->user)->get('/auth/onboarding/contact')->assertOk()->assertSee('name="phone"', false);
    $this->actingAs($this->user)->post('/auth/onboarding/contact', ['phone' => '0700', 'name' => 'Mallory'])->assertRedirect('/dashboard');

    expect($this->user->fresh()->getAttribute('phone'))->toBe('0700')
        ->and($this->user->fresh()->name)->toBe('Ada');
});

it('has no page for a step that was not declared, and none for a guest', function (): void {
    $this->get('/auth/onboarding/contact')->assertRedirect();
    $this->actingAs($this->user)->get('/auth/onboarding/contact')->assertNotFound();
});

it('asks for the password again before showing the account page', function (): void {
    $this->actingAs($this->user)->get('/auth/user/account')->assertRedirect(route('password.confirm'));
    $this->actingAs($this->user)->withSession($this->confirmed)->get('/auth/user/account')->assertOk();
});

it('downloads the account\'s data without its credentials', function (): void {
    $response = $this->actingAs($this->user)->withSession($this->confirmed)->post('/auth/user/account/export');

    $response->assertOk()->assertDownload('account-data.json');
    $data = json_decode($response->streamedContent(), true);
    expect($data['account'])->toHaveKey('email', 'ada@example.com')->not->toHaveKeys(['password', 'remember_token']);
});

it('keeps the account when the password is wrong', function (): void {
    $this->actingAs($this->user)->withSession($this->confirmed)->from('/auth/user/account')
        ->delete('/auth/user/account', ['password' => TestCredentials::password('wrong')])
        ->assertRedirect('/auth/user/account')->assertSessionHasErrors('password');

    expect(User::query()->count())->toBe(1);
});

it('closes the account and signs out', function (): void {
    $this->actingAs($this->user)->withSession($this->confirmed)
        ->delete('/auth/user/account', ['password' => TestCredentials::password()])
        ->assertRedirect(route('laranail-auth.login'));

    expect(User::query()->count())->toBe(0);
    $this->assertGuest();
});
