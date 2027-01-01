<?php

declare(strict_types=1);

namespace Tests;

use FilesystemIterator;
use RecursiveIteratorIterator;
use Workbench\App\Models\User;
use RecursiveDirectoryIterator;
use Illuminate\Support\Facades\Http;
use Illuminate\Filesystem\Filesystem;
use Laravel\Fortify\FortifyServiceProvider;
use Laravel\Sanctum\SanctumServiceProvider;
use Laravel\Passkeys\PasskeysServiceProvider;
use Simtabi\Laranail\AuthKit\Preset\Features;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use Simtabi\Laranail\Otp\Providers\OtpServiceProvider;
use Simtabi\Laranail\AuthKit\Providers\AuthKitServiceProvider;
use Simtabi\Laranail\Captcha\Providers\CaptchaServiceProvider;
use Simtabi\Laranail\AuthKit\Preset\Providers\PresetServiceProvider;

abstract class TestCase extends OrchestraTestCase
{
    /**
     * authkit checks new passwords against Have I Been Pwned by default. Answer its range API here,
     * found in nothing, so no test reaches the network; it fails open anyway, which is how a missing
     * fake would go unnoticed.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['api.pwnedpasswords.com/range/*' => Http::response('', 200)]);
    }

    /**
     * Tests publish views, routes and config into the scratch application, where another parallel
     * worker would read them. Each worker gets its own copy; a serial run keeps the shared one.
     */
    public static function applicationBasePath()
    {
        static $own = null;
        $token = getenv('TEST_TOKEN');

        if ($token === false || $token === '') {
            return parent::applicationBasePath();
        }

        return $own ??= self::copyApplication((string) parent::applicationBasePath(), $token);
    }

    protected function getPackageProviders($app): array
    {
        return [
            FortifyServiceProvider::class,
            SanctumServiceProvider::class,
            PasskeysServiceProvider::class,
            OtpServiceProvider::class,
            AuthKitServiceProvider::class,
            CaptchaServiceProvider::class,
            PresetServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        // Generated per run rather than a literal: a scanner cannot tell a placeholder key from a
        // real one, and this line blocks any commit that touches this file.
        $app['config']->set('app.key', 'base64:' . base64_encode(random_bytes(32)));
        $app['config']->set('database.default', 'testing');
        $driver = getenv('DB_CONNECTION') ?: 'sqlite';
        $connection = $app['config']->get("database.connections.{$driver}", []);
        $connection['driver'] = $driver;

        if ($driver === 'sqlite') {
            $connection['database'] = getenv('DB_DATABASE') ?: ':memory:';
            $connection['prefix'] = '';
            $connection['foreign_key_constraints'] = true;
        }

        $app['config']->set('database.connections.testing', $connection);

        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('laranail.authkit.user_model', User::class);

        $app['config']->set('laranail.authkit-preset.stack', 'blade');
        $app['config']->set('laranail.authkit-preset.features', [
            Features::login(),
            Features::registration(),
            Features::logout(),
            Features::api(),
            Features::passwordReset(),
            Features::updateProfileInformation(),
            Features::updatePasswords(),
            Features::emailVerification(),
            Features::passkeys(),
        ]);
    }

    protected function defineDatabaseMigrations(): void
    {
        \Orchestra\Testbench\load_migration_paths($this->app, [
            dirname(__DIR__) . '/vendor/orchestra/testbench-core/laravel/migrations',
            dirname(__DIR__) . '/vendor/laravel/fortify/database/migrations',
            dirname(__DIR__) . '/vendor/laranail/authkit/database/migrations/passkeys',
            // authkit turns account lockout on by default, and every sign-in reads this table.
            dirname(__DIR__) . '/vendor/laranail/authkit/database/migrations/lockout',
            dirname(__DIR__) . '/vendor/laravel/sanctum/database/migrations',
            // The second user population of the multi-guard tests. A migration, not a table made
            // inside a test: DDL commits the test's transaction on MySQL.
            dirname(__DIR__) . '/workbench/database/migrations',
        ]);
    }

    private static function copyApplication(string $from, string $token): string
    {
        $to = sys_get_temp_dir() . '/authkit-preset-app-' . $token . '-' . getmypid();
        $files = new Filesystem;
        $files->deleteDirectory($to);
        $files->ensureDirectoryExists($to);
        // The temporary directory is a symlink on macOS, and the framework reports real paths.
        $to = (string) realpath($to);

        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($from, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($entries as $entry) {
            $target = $to . substr($entry->getPathname(), strlen($from));

            match (true) {
                $entry->isLink() => symlink((string) readlink($entry->getPathname()), $target),
                $entry->isDir()  => $files->ensureDirectoryExists($target),
                default          => $files->copy($entry->getPathname(), $target),
            };
        }

        register_shutdown_function(static fn () => $files->deleteDirectory($to));

        return $to;
    }
}
