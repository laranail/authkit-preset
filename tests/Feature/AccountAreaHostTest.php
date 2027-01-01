<?php

declare(strict_types=1);

use Workbench\App\Models\Admin;
use Illuminate\Support\Facades\Schema;
use Workbench\App\Models\VerifiedUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

/** The customers on an account.* host, the staff on an auth.* host of their own. */
trait AccountAreaHostEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', VerifiedUser::class);
        $app['config']->set('laranail.authkit.user_model', VerifiedUser::class);
        $app['config']->set('laranail.authkit-preset.domain', 'account.example.test');
        $app['config']->set('laranail.authkit-preset.prefix.web', '');

        AuthPreset::account()->path('')->domain('account.example.test')->register();
        AuthPreset::account('staff')->names('first_name', 'last_name')->register();
        AuthPreset::addGuard('staff')->model(HostedStaff::class)->domain('auth.example.test')->prefix('')->register();
    }
}

class HostedStaff extends Admin implements MustVerifyEmail
{
    protected $table = 'admins';
}

uses(AccountAreaHostEnvironment::class);

beforeEach(function (): void {
    Schema::table('admins', function (Blueprint $table): void {
        $table->string('first_name')->nullable();
        $table->string('last_name')->nullable();
    });
});

it('serves the account pages on the sign-in host, and nowhere else', function (): void {
    $user = VerifiedUser::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => TestCredentials::password(), 'email_verified_at' => now()]);

    expect(route('laranail-auth.account-area.profile'))->toBe('http://account.example.test/profile')
        ->and(route('login'))->toBe('http://account.example.test/login');

    $this->actingAs($user)->get('http://account.example.test/profile')->assertOk();
    $this->actingAs($user)->get('http://localhost/profile')->assertNotFound();
    $this->actingAs($user)->get('http://auth.example.test/profile')->assertNotFound();
});

it('gives staff an account area on their own host, with split names', function (): void {
    $staff = HostedStaff::forceCreate(['name' => 'Sam', 'email' => 'sam@example.com', 'password' => bcrypt(TestCredentials::password())]);
    $staff->forceFill(['first_name' => 'Sam', 'last_name' => 'Doe', 'email_verified_at' => now()])->save();

    $this->get('http://auth.example.test/account/profile')->assertRedirect('http://auth.example.test/login');

    $this->actingAs($staff, 'staff')->get('http://auth.example.test/account/profile')
        ->assertOk()->assertSee('name="first_name"', false)->assertSee('name="last_name"', false)->assertSee('Sam Doe');

    $this->actingAs($staff, 'staff')->put('http://auth.example.test/account/profile', ['first_name' => 'Samira', 'last_name' => 'Doe'])
        ->assertRedirect('http://auth.example.test/account/profile')->assertSessionHasNoErrors();

    expect($staff->fresh()->getAttribute('first_name'))->toBe('Samira')
        ->and($staff->fresh()->name)->toBe('Sam');

    $this->actingAs($staff->fresh(), 'staff')->get('http://auth.example.test/dashboard')
        ->assertOk()->assertSee('Welcome back, Samira Doe.');
});

it('keeps the session cookie to its host', function (): void {
    $cookie = $this->get('http://account.example.test/login')->assertOk()->getCookie(config('session.cookie'), false);

    expect($cookie)->not->toBeNull()
        ->and($cookie->getDomain())->toBeNull()
        ->and(config('session.domain'))->toBeNull();
});
