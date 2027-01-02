<?php

declare(strict_types=1);

use Workbench\App\Models\VerifiedUser;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\AuthKit\Contracts\SecurityQuestionsInterface;

/** Needs an AuthKit release with security questions; older ones have no page to test. */
trait SecurityQuestionsEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', VerifiedUser::class);
        $app['config']->set('laranail.authkit.user_model', VerifiedUser::class);
        $app['config']->set('laranail.authkit.security_questions.enabled', true);

        AuthPreset::account()->register();
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        $path = dirname(__DIR__, 2) . '/vendor/laranail/authkit/database/migrations/security-questions';

        if (is_dir($path)) {
            \Orchestra\Testbench\load_migration_paths($this->app, [$path]);
        }
    }
}

uses(SecurityQuestionsEnvironment::class);

$missing = ! interface_exists(SecurityQuestionsInterface::class);

beforeEach(function (): void {
    $this->user = VerifiedUser::forceCreate([
        'name' => 'Ada', 'email' => 'ada@example.com', 'password' => TestCredentials::password(), 'email_verified_at' => now(),
    ]);
});

it('asks for the password again before the questions', function (): void {
    $this->actingAs($this->user)->get('/account/security/questions')->assertRedirect(route('password.confirm'));
})->skip($missing, 'AuthKit without security questions');

it('saves the answers and never shows them again', function (): void {
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()]);
    $this->get('/account/security')->assertSee(url('/account/security/questions'));

    $this->put('/account/security/questions', [
        'questions' => ['first_concert', 'first_vehicle', 'first_trip'],
        'answers'   => ['Fela Kuti', 'Blue bicycle', 'Mombasa'],
    ])->assertRedirect(url('/account/security/questions'))->assertSessionHasNoErrors();

    $questions = app(SecurityQuestionsInterface::class);

    expect($questions->answered($this->user))->toBe(['first_concert', 'first_vehicle', 'first_trip'])
        ->and($questions->verify($this->user, ['first_concert' => 'fela kuti', 'first_vehicle' => 'blue bicycle', 'first_trip' => 'mombasa']))->toBeTrue();
    $this->get('/account/security/questions')->assertOk()->assertDontSee('Mombasa');
})->skip($missing, 'AuthKit without security questions');

it('keeps refused answers out of the session', function (): void {
    $this->actingAs($this->user)->withSession(['auth.password_confirmed_at' => time()])
        ->put('/account/security/questions', ['questions' => ['first_concert'], 'answers' => ['Fela Kuti']])
        ->assertSessionHasErrorsIn('securityQuestions', ['security_answers']);

    expect(session()->getOldInput())->toBe(['questions' => ['first_concert']]);
})->skip($missing, 'AuthKit without security questions');
