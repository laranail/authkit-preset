<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Workbench\App\Models\VerifiedUser;
use Illuminate\Database\Schema\Blueprint;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\Username\Providers\UsernameServiceProvider;

trait UsernameRulesEnvironment
{
    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), UsernameServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', VerifiedUser::class);
        $app['config']->set('laranail.authkit.user_model', VerifiedUser::class);
        $app['config']->set('laranail.authkit.login.identifiers', ['email', 'username']);

        AuthPreset::account()->register();
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        \Orchestra\Testbench\load_migration_paths($this->app, [dirname(__DIR__, 2) . '/vendor/laranail/username/database/migrations']);
    }
}

uses(UsernameRulesEnvironment::class);

beforeEach(function (): void {
    Schema::table('users', fn (Blueprint $table) => $table->string('username')->nullable()->unique());

    $this->actingAs(VerifiedUser::forceCreate([
        'name' => 'Ada', 'email' => 'ada@example.com', 'password' => TestCredentials::password(), 'email_verified_at' => now(),
    ]))->withSession(['auth.password_confirmed_at' => time()]);
});

it('applies laranail/username\'s reserved names when it is installed', function (): void {
    $this->from('/account/username')->put('/account/username', ['username' => 'admin'])
        ->assertSessionHasErrorsIn('updateProfileInformation', ['username']);

    $this->put('/account/username', ['username' => 'lovelace'])->assertSessionHasNoErrors();

    expect(auth()->user()->fresh()->getAttribute('username'))->toBe('lovelace');
});
