<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\AuthKit\Enums\RegistrationPath;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\AuthKit\Contracts\RegistrationPolicyInterface;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth\RegisterController;

/**
 * An additional mount is usually staff or administrators, so it registers nobody unless it says so.
 * `admin` says nothing, `partner` opts in, and `staff` sets something that is not `true`.
 */
trait AdditionalMountRegistrationEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        foreach (['admin', 'partner', 'staff'] as $guard) {
            $app['config']->set("auth.guards.{$guard}", ['driver' => 'session', 'provider' => 'users']);
        }

        $app['config']->set('laranail.authkit-preset.guards', [
            'admin'   => ['prefix' => 'admin/auth', 'name' => 'admin.'],
            'partner' => ['prefix' => 'partner/auth', 'name' => 'partner.', 'registration' => true],
            'staff'   => ['prefix' => 'staff/auth', 'name' => 'staff.', 'registration' => 'yes'],
        ]);
    }
}

uses(AdditionalMountRegistrationEnvironment::class);

/** @return array<string, string> */
function registrationForm(): array
{
    return [
        'name'                  => 'New Person',
        'email'                 => 'new-person@example.test',
        'password'              => TestCredentials::password('register'),
        'password_confirmation' => TestCredentials::password('register'),
    ];
}

it('mounts no registration for a population that has not opted in', function (string $mount): void {
    expect(Route::has("laranail-auth.{$mount}.register"))->toBeFalse()
        ->and(Route::has("laranail-auth.{$mount}.register.store"))->toBeFalse();

    $this->get("{$mount}/auth/register")->assertNotFound();
    $this->post("{$mount}/auth/register", registrationForm())->assertNotFound();

    expect(User::query()->where('email', 'new-person@example.test')->exists())->toBeFalse();
})->with(['admin', 'staff']);

it('does not link to registration from that population\'s sign-in page', function (): void {
    $this->get(route('laranail-auth.admin.login'))
        ->assertOk()
        ->assertDontSee('admin/auth/register');
});

it('registers on a mount that opted in, and on the primary mount as before', function (string $prefix, string $guard): void {
    $this->get("{$prefix}/register")->assertOk();
    $this->get("{$prefix}/login")->assertSee("{$prefix}/register");

    $this->post("{$prefix}/register", registrationForm())->assertSessionHasNoErrors();

    $this->assertAuthenticated($guard);
})->with([
    'primary' => ['auth', 'web'],
    'partner' => ['partner/auth', 'partner'],
]);

it('refuses a published copy of the old routes, which still mounts registration', function (): void {
    Route::middleware(['web', 'guest:admin'])->group(function (): void {
        Route::get('admin/auth/register', [RegisterController::class, 'create'])->name('laranail-auth.admin.register');
        Route::post('admin/auth/register', [RegisterController::class, 'store'])->name('laranail-auth.admin.register.store');
    });

    $this->get('admin/auth/register')->assertNotFound();
    $this->post('admin/auth/register', registrationForm());

    expect(User::query()->where('email', 'new-person@example.test')->exists())->toBeFalse();
    $this->assertGuest('admin');
});

/** authkit-social-login mounts its callback per mount and asks this policy before creating an account. */
it('refuses a provider sign-up on a population that has not opted in', function (string $uri, string $name, string $answer): void {
    Route::get($uri, fn () => app(RegistrationPolicyInterface::class)->allows(RegistrationPath::Provider) ? 'allowed' : 'refused')
        ->name($name);

    $this->get($uri)->assertContent($answer);
})->with([
    'not opted in'          => ['admin/auth/social/x/callback', 'laranail-auth.admin.social.callback', 'refused'],
    'opted in'              => ['partner/auth/social/x/callback', 'laranail-auth.partner.social.callback', 'allowed'],
    'primary'               => ['auth/social/x/callback', 'laranail-auth.social.callback', 'allowed'],
    'an application\'s own' => ['tools/people', 'laranail-auth.admin.people.store', 'allowed'],
]);
