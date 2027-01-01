<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Workbench\App\Models\VerifiedUser;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

beforeEach(function (): void {
    config()->set('auth.providers.users.model', VerifiedUser::class);
});

function accountArea(array $area, string $guard = 'web'): void
{
    config()->set('laranail.authkit-preset.account.' . $guard, $area);
}

it('registers nothing until asked for', function (): void {
    $names = array_filter(
        array_keys(app('router')->getRoutes()->getRoutesByName()),
        static fn (string $name): bool => str_contains($name, 'account-area.'),
    );

    expect($names)->toBe([]);
    $this->get('/account')->assertNotFound();
});

it('refuses account pages on another host than the sign-in', function (string $signIn, string $accountHost): void {
    config()->set('laranail.authkit-preset.domain', $signIn);
    accountArea(['path' => 'account', 'domain' => $accountHost]);

    AuthPreset::assertAccountAreas();
})->with([
    'beside an auth host'    => ['auth.example.test', 'account.example.test'],
    'beside an account host' => ['account.example.test', 'auth.example.test'],
])->throws(InvalidArgumentException::class, 'Both must be on one host');

it('refuses an account host while sign-in answers on every host, as the routes load', function (): void {
    accountArea(['path' => 'account', 'domain' => 'account.example.test']);

    require dirname(__DIR__, 2) . '/routes/web.php';
})->throws(InvalidArgumentException::class, 'signs in on every host');

it('refuses an empty path without a host', function (): void {
    accountArea(['path' => '']);

    AuthPreset::assertAccountAreas();
})->throws(InvalidArgumentException::class, 'takes the site root');

it('refuses a guard with no sign-in pages', function (): void {
    accountArea(['path' => 'account'], 'ghost');

    AuthPreset::assertAccountAreas();
})->throws(InvalidArgumentException::class, 'no sign-in pages');

it('refuses an account that cannot verify its address', function (): void {
    config()->set('auth.providers.users.model', User::class);
    accountArea(['path' => 'account']);

    AuthPreset::assertAccountAreas();
})->throws(LogicException::class, 'MustVerifyEmail');

it('refuses another set of name columns', function (): void {
    AuthPreset::account()->names('nickname');
})->throws(InvalidArgumentException::class);

it('puts a second guard on the main host under its name, in its own session', function (): void {
    config()->set('laranail.authkit-preset.guards.staff', ['prefix' => 'staff/auth', 'name' => 'staff.', 'session_paths' => ['staff/auth']]);
    accountArea(['path' => 'account']);
    accountArea(['path' => 'account'], 'staff');

    expect(AuthPreset::accountArea('staff')['path'])->toBe('staff/account')
        ->and(AuthPreset::sessionGuardForPath('staff/account/profile'))->toBe('staff')
        ->and(AuthPreset::sessionGuardForPath('account/profile'))->toBeNull();
});
