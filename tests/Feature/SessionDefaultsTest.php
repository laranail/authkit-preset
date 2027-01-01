<?php

declare(strict_types=1);

use Workbench\App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Contracts\Config\Repository;
use Simtabi\Laranail\AuthKit\Preset\Commands\InstallCommand;
use Simtabi\Laranail\AuthKit\Preset\Support\SessionDefaults;

trait SessionDefaultsEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.admins', ['driver' => 'eloquent', 'model' => Admin::class]);
        $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'admins']);
        $app['config']->set('laranail.authkit-preset.guards', ['admin' => ['prefix' => 'admin/auth', 'name' => 'admin.']]);
        $app['config']->set('laranail.authkit-preset.session', ['remember_minutes' => 43200, 'host_cookie' => true]);
        $app['config']->set('session.secure', true);
        $app['config']->set('session.path', '/');
        $app['config']->set('session.domain', null);
        $app['config']->set('session.cookie', 'app-session');
    }
}

uses(SessionDefaultsEnvironment::class);

/** @param array<string, mixed> $config */
function applySessionDefaults(array $config): Repository
{
    $repository = app(Repository::class);
    $repository->set([
        'session.cookie' => 'app-session',
        'session.secure' => true,
        'session.path'   => '/',
        'session.domain' => null,
        ...$config,
    ]);
    SessionDefaults::apply($repository);

    return $repository;
}

it('gives the session cookie the host prefix when the browser would accept it', function (): void {
    expect(config('session.cookie'))->toBe('__Host-app-session');
});

it('leaves the cookie name alone where the host prefix would break sign-in', function (array $config): void {
    expect(applySessionDefaults($config)->get('session.cookie'))->toBe('app-session');
})->with([
    'plain http'    => [['session.secure' => false]],
    'secure unset'  => [['session.secure' => null]],
    'shared domain' => [['session.domain' => '.example.test']],
    'narrow path'   => [['session.path' => '/app']],
    'switched off'  => [['laranail.authkit-preset.session.host_cookie' => false]],
]);

it('does not prefix a prefixed cookie name again', function (): void {
    expect(applySessionDefaults(['session.cookie' => '__Secure-app'])->get('session.cookie'))->toBe('__Secure-app')
        ->and(applySessionDefaults(['session.cookie' => '__Host-app'])->get('session.cookie'))->toBe('__Host-app');
});

it('shortens remember me on every mount guard', function (): void {
    foreach (['web', 'admin'] as $guard) {
        expect(config("auth.guards.{$guard}.remember"))->toBe(43200);
        $duration = (new ReflectionMethod(Auth::guard($guard), 'getRememberDuration'))->invoke(Auth::guard($guard));
        expect($duration)->toBe(43200);
    }
});

it('keeps a remember duration the application set for a guard', function (): void {
    expect(applySessionDefaults(['auth.guards.admin.remember' => 60])->get('auth.guards.admin.remember'))->toBe(60);
});

it('adds the session defaults to the env files without replacing what is there', function (): void {
    $configure = (new ReflectionClass(InstallCommand::class))->getMethod('configureEnvironment');
    $command = Artisan::all()['laranail::authkit-preset.install'];
    $env = (string) tempnam(sys_get_temp_dir(), 'authkit-preset-env-');
    $example = (string) tempnam(sys_get_temp_dir(), 'authkit-preset-env-example-');
    file_put_contents($env, "SESSION_LIFETIME=120\n");
    file_put_contents($example, "APP_KEY=\n");

    try {
        $configure->invoke($command, false, $env, $example);

        expect((string) file_get_contents($env))
            ->toContain('SESSION_LIFETIME=120')
            ->not->toContain('SESSION_LIFETIME=60')
            ->and((string) file_get_contents($example))->toContain('SESSION_LIFETIME=60');

        foreach ([$env, $example] as $path) {
            expect((string) file_get_contents($path))
                ->toContain('AUTHKIT_SESSIONS_ABSOLUTE_LIFETIME_MINUTES=1440')
                ->toContain('AUTHKIT_PRESET_REMEMBER_MINUTES=43200')
                ->toContain('AUTHKIT_PRESET_HOST_COOKIE=true');
        }
    } finally {
        unlink($env);
        unlink($example);
    }
});

it('replaces only the skeleton session lifetime, and only once confirmed', function (string $before, bool $answer, string $after): void {
    $shorten = (new ReflectionClass(InstallCommand::class))->getMethod('shortenSkeletonLifetime');
    $env = (string) tempnam(sys_get_temp_dir(), 'authkit-preset-env-');
    file_put_contents($env, $before);

    try {
        $shorten->invoke(Artisan::all()['laranail::authkit-preset.install'], $env, static fn (): bool => $answer);

        expect((string) file_get_contents($env))->toBe($after);
    } finally {
        unlink($env);
    }
})->with([
    'confirmed'      => ["A=1\nSESSION_LIFETIME=120\nB=2\n", true, "A=1\nSESSION_LIFETIME=60\nB=2\n"],
    'declined'       => ["SESSION_LIFETIME=120\n", false, "SESSION_LIFETIME=120\n"],
    'somebody chose' => ["SESSION_LIFETIME=240\n", true, "SESSION_LIFETIME=240\n"],
]);
