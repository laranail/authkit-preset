<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

/**
 * AuthKit's session lifetime signs out its configured guard only. A browser signed in on another
 * mount with "remember me" must lose that cookie too, or it signs straight back in.
 */
trait SecondaryMountSessionExpiryEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
        $app['config']->set('laranail.authkit-preset.guards', [
            'admin' => ['prefix' => 'admin/auth', 'name' => 'admin.'],
        ]);
    }
}

uses(SecondaryMountSessionExpiryEnvironment::class);

it('signs an additional guard out for good when its session expires', function (string $route, string $method): void {
    $admin = User::factory()->create(['password' => Hash::make(TestCredentials::password())]);
    $recaller = Auth::guard('admin')->getRecallerName();

    $cookie = (string) $this->post(route('laranail-auth.admin.login.store'), [
        'email'    => $admin->email,
        'password' => TestCredentials::password(),
        'remember' => '1',
    ])->assertRedirect()->getCookie($recaller)?->getValue();

    expect($cookie)->not->toBe('');

    // The browser sends its remember-me cookie with every request from here on.
    $this->withCookie($recaller, $cookie);

    config(['laranail.authkit.sessions.absolute_lifetime_minutes' => 60]);
    $this->get(route('laranail-auth.admin.dashboard'))->assertOk();
    $this->travel(61)->minutes();

    $this->{$method}(route($route), ['password' => TestCredentials::password()])
        ->assertRedirect(route('laranail-auth.admin.login'))
        ->assertCookieExpired($recaller);

    // The same cookie, replayed against a new session, signs nobody in.
    Auth::forgetGuards();
    app('cookie')->flushQueuedCookies();
    $this->flushSession();

    $this->get(route('laranail-auth.admin.dashboard'))->assertRedirect();
    $this->assertGuest('admin');
})->with([
    'a page'    => ['laranail-auth.admin.dashboard', 'get'],
    'an unlock' => ['laranail-auth.admin.user-lock.unlock', 'post'],
]);
