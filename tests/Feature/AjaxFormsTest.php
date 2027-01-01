<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\AnswerAjaxWithJson;

trait AjaxEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('laranail.authkit-preset.ajax.enabled', true);
    }
}

uses(AjaxEnvironment::class);

beforeEach(function (): void {
    $this->user = User::query()->create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => TestCredentials::password()]);
});

$ajax = [AnswerAjaxWithJson::HEADER => '1', 'Accept' => 'text/html'];

it('answers a refused sign-in with the field errors and shows them once', function () use ($ajax): void {
    $response = $this->from('/auth/login')->post('/auth/login', ['email' => 'ada@example.com', 'password' => TestCredentials::password('wrong')], $ajax);

    $response->assertStatus(422)->assertJsonStructure(['message', 'errors' => ['email']]);
    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(session()->has('errors'))->toBeFalse();
    $this->assertGuest();
});

it('answers a sign-in with where to go', function () use ($ajax): void {
    $this->post('/auth/login', ['email' => 'ada@example.com', 'password' => TestCredentials::password()], $ajax)
        ->assertOk()
        ->assertJsonPath('redirect', url('/dashboard'));
    $this->assertAuthenticatedAs($this->user);
});

it('leaves an ordinary submission as a redirect', function (): void {
    $this->from('/auth/login')->post('/auth/login', ['email' => 'ada@example.com', 'password' => TestCredentials::password('wrong')])
        ->assertRedirect('/auth/login')->assertSessionHasErrors('email');
});

it('puts the script and its toasts on the page', function (): void {
    $this->get('/auth/login')->assertOk()
        ->assertSee('data-authkit-ajax-root', false)
        ->assertSee('vendor/laranail-authkit-preset/authkit-ajax.js', false)
        ->assertSee('alpine-csp.min.js', false);
});

it('ships every asset the page asks for', function (): void {
    foreach (['authkit-ajax.js', 'authkit-ajax.css', 'alpine-csp.min.js', 'alpine-license.md'] as $asset) {
        expect(dirname(__DIR__, 2) . '/resources/dist/' . $asset)->toBeReadableFile();
    }
});
