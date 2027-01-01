<?php

declare(strict_types=1);

use Workbench\App\Models\VerifiedUser;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

trait NoSecurityQuestionsEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', VerifiedUser::class);

        AuthPreset::account()->register();
    }
}

uses(NoSecurityQuestionsEnvironment::class);

it('has no security question page while AuthKit has them off', function (): void {
    expect(app('router')->has('laranail-auth.account-area.security.questions'))->toBeFalse()
        ->and(app('router')->has('laranail-auth.account-area.security'))->toBeTrue();
});
