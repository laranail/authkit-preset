<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Workbench\App\Models\VerifiedUser;
use Illuminate\Database\Schema\Blueprint;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

/** Split names: the username rules are applied without AuthKit's profile action, which writes `name`. */
trait SplitUsernameEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', VerifiedUser::class);
        $app['config']->set('laranail.authkit.user_model', VerifiedUser::class);
        $app['config']->set('laranail.authkit.login.identifiers', ['email', 'username']);
        $app['config']->set('laranail.authkit.usernames.change_every_days', 30);

        AuthPreset::account()->names('first_name', 'last_name')->register();
    }
}

uses(SplitUsernameEnvironment::class);

it('changes a username and holds the account to the cooldown', function (): void {
    Schema::table('users', function (Blueprint $table): void {
        $table->string('username')->nullable()->unique();
        $table->timestamp('username_set_at')->nullable();
    });
    $user = VerifiedUser::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => TestCredentials::password(), 'email_verified_at' => now()])->fresh();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $this->put('/account/username', ['username' => 'ada'])->assertSessionHasNoErrors();
    $this->put('/account/username', ['username' => 'lovelace'])->assertSessionHasErrorsIn('updateProfileInformation', ['username']);

    expect($user->fresh()->getAttribute('username'))->toBe('ada');
});
