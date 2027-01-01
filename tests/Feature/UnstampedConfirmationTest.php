<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Workbench\App\Models\Admin;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

/** A confirmation no mounted page recorded does not say whose it was. */
trait UnstampedConfirmationEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);

        AuthPreset::addGuard('admin')->model(Admin::class)->prefix('admin/auth')->sharedSession()->register();
    }
}

uses(UnstampedConfirmationEnvironment::class);

it('does not open another guard pages with it', function (): void {
    $admin = (new Admin)->forceFill(['id' => 1, 'email' => 'admin@example.com']);

    $this->actingAs($admin, 'admin')->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('laranail-auth.admin.user-profile-information.edit'))
        ->assertRedirect(route('laranail-auth.admin.password.confirm'));
});
