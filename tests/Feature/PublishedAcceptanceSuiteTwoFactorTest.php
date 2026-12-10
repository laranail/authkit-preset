<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

require_once dirname(__DIR__, 2) . '/stubs/tests/Feature/AuthKit/AuthKitAcceptanceTest.php';

/** The published suite again, with two-factor authentication switched on, so its last check runs. */
final class PublishedAcceptanceSuiteTwoFactorTest extends AuthKit\AuthKitAcceptanceTest
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! Schema::hasColumn('users', 'two_factor_method')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('two_factor_method')->default('none');
            });
        }
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('laranail.authkit.two_factor.enabled', true);
        $app['config']->set('laranail.authkit-preset.features', [...$app['config']->get('laranail.authkit-preset.features'), 'two-factor-authentication']);
    }
}
