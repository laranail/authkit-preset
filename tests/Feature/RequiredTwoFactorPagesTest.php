<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Auth\SessionGuard;
use PragmaRX\Google2FA\Google2FA;
use Simtabi\Laranail\AuthKit\Services\TwoFactorAuthentication;

/** `requireTwoFactor()` covers the browser pages, not only the API. */
trait RequiredTwoFactorEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        // The preset's own feature stays off: the requirement alone must bring the pages.
        $app['config']->set('laranail.authkit.two_factor.required', true);
        $app['config']->set('auth.providers.users.model', User::class);
    }
}

uses(RequiredTwoFactorEnvironment::class);

beforeEach(function (): void {
    ensureTwoFactorMethodColumn();
});

function enrolledUser(): User
{
    $user = User::factory()->create();
    $twoFactor = app(TwoFactorAuthentication::class);
    $secret = $twoFactor->begin($user)['secret'];
    (void) $twoFactor->confirm($user, (new Google2FA)->getCurrentOtp($secret));

    return $user->fresh();
}

function signedInToWeb(object $test, User $user, array $session = []): object
{
    return $test->withSession(['login_web_' . sha1(SessionGuard::class) => $user->getKey(), ...$session]);
}

it('sends an account without a factor to enrol', function (string $route): void {
    signedInToWeb($this, User::factory()->create())
        ->get(route($route))
        ->assertRedirect(route('laranail-auth.user-two-factor.index'));
})->with(['dashboard', 'laranail-auth.user-password.edit']);

it('lets that account reach the enrolment page, behind a fresh password', function (): void {
    signedInToWeb($this, User::factory()->create(), ['auth.password_confirmed_at' => time()])
        ->get(route('laranail-auth.user-two-factor.index'))
        ->assertOk();
});

it('signs out a session that never answered the factor it holds', function (string $route): void {
    signedInToWeb($this, enrolledUser(), ['auth.password_confirmed_at' => time()])
        ->get(route($route))
        ->assertRedirect(route('laranail-auth.login'));

    $this->assertGuest('web');
})->with(['dashboard', 'laranail-auth.user-two-factor.index']);

it('opens the pages to a session that answered it', function (): void {
    $user = enrolledUser();

    signedInToWeb($this, $user, ['authkit.two_factor_verified_for.web' => (string) $user->getKey()])
        ->get(route('dashboard'))
        ->assertOk();
});

it('answers a JSON caller with the reason', function (): void {
    signedInToWeb($this, User::factory()->create())
        ->getJson(route('dashboard'))
        ->assertForbidden()
        ->assertJsonPath('status', 'two_factor_enrolment_required');
});

it('offers the alias for the application own pages', function (): void {
    expect(app('router')->getMiddleware())->toHaveKey('laranail-authkit-preset-two-factor');
});
