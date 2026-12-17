<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Blade;

/**
 * The modal, steps, secret key and alert are reusable blocks; the two-factor setup component is built
 * from them. Each is checked on its own, and the setup page is checked as a person receives it.
 */
trait ModalComponentsEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('laranail.authkit.two_factor.enabled', true);
        $app['config']->set('laranail.authkit-preset.features', [
            ...$app['config']->get('laranail.authkit-preset.features'),
            'two-factor-authentication',
        ]);
    }
}

uses(ModalComponentsEnvironment::class);

beforeEach(function (): void {
    ensureTwoFactorMethodColumn();
});

it('renders a labelled dialog with a title, a close button, a footer and the open state', function (): void {
    $html = Blade::render('<x-laranail-authkit-preset::modal id="demo" title="Confirm it" :open="true" close-url="/back">Body text<x-slot:footer>Buttons</x-slot:footer></x-laranail-authkit-preset::modal>');

    expect($html)
        ->toContain('<dialog id="demo"')
        ->toContain('aria-labelledby="demo-title"')
        ->toContain('id="demo-title"')->toContain('Confirm it')
        ->toContain(' open data-modal-open-on-load')
        ->toContain('data-modal-close-url="/back"')
        ->toContain('data-modal-close')
        ->toContain('Body text')->toContain('Buttons');
});

it('closed by default, with no footer when none is given', function (): void {
    $html = Blade::render('<x-laranail-authkit-preset::modal id="quiet" title="Quiet">Only body</x-laranail-authkit-preset::modal>');

    preg_match('/<dialog[^>]*>/s', $html, $tag);

    expect($tag[0] ?? '')->not->toContain('open')->not->toContain('data-modal-close-url')
        ->and($html)->not->toContain('border-t border-gray-100 px-6 py-4');
});

it('includes the shared script once, however many components need it', function (): void {
    $html = Blade::render('<x-laranail-authkit-preset::modal id="a" title="A">x</x-laranail-authkit-preset::modal><x-laranail-authkit-preset::modal id="b" title="B"><x-laranail-authkit-preset::secret-key value="ABC" /></x-laranail-authkit-preset::modal>');

    expect(substr_count($html, 'data-modal-ready'))->toBeGreaterThan(0)
        ->and(substr_count($html, 'document.addEventListener(\'DOMContentLoaded\''))->toBe(1);
});

it('shows a secret key in groups and copies it whole', function (): void {
    $html = Blade::render('<x-laranail-authkit-preset::secret-key value="Y77CFN2D76JBJL" :group-size="4" />');

    expect($html)->toContain('Y77C FN2D 76JB JL')->toContain('data-copy="Y77CFN2D76JBJL"')->toContain('aria-label="Copy key"');
});

it('numbers steps', function (): void {
    $html = Blade::render('<x-laranail-authkit-preset::steps><x-laranail-authkit-preset::step :number="1">One</x-laranail-authkit-preset::step><x-laranail-authkit-preset::step :number="2">Two</x-laranail-authkit-preset::step></x-laranail-authkit-preset::steps>');

    expect($html)->toContain('<ol')->toContain('>1</span>')->toContain('>2</span>')->toContain('One')->toContain('Two');
});

it('has four alert tones and refuses another', function (): void {
    foreach (['info', 'warning', 'danger', 'success'] as $type) {
        expect(Blade::render('<x-laranail-authkit-preset::alert type="' . $type . '">Heads up</x-laranail-authkit-preset::alert>'))->toContain('Heads up');
    }

    $message = '';

    try {
        Blade::render('<x-laranail-authkit-preset::alert type="loud">x</x-laranail-authkit-preset::alert>');
    } catch (Throwable $e) {
        $message = $e->getMessage();
    }

    expect($message)->toContain('Unknown alert type [loud]');
});

it('lets the code field take a look of its own, whatever the application chose', function (): void {
    config()->set('laranail.authkit-preset.code_input.variant', 'grouped');

    $html = Blade::render('<x-laranail-authkit-preset::code-input variant="segmented" size="lg" />');

    expect($html)->toContain('data-otp-variant="segmented"')->toContain('data-otp-size="lg"')->not->toContain('data-otp-groups');
});

it('renders authenticator setup as a modal with the steps of the design', function (): void {
    $user = User::factory()->create();

    $html = $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->post(route('user-two-factor.begin'))
        ->assertOk()
        ->getContent();

    expect($html)
        ->toContain('<dialog id="two-factor-setup"')->toContain('Two-factor authentication')
        ->toContain('aria-label="QR code for your authenticator app"')
        ->toContain('Google Authenticator')->toContain('Duo Mobile')->toContain('Authy')
        ->toContain('data-copy="')
        ->toContain('Enter the 6 figure confirmation code shown on the app:')
        ->toContain('data-otp-variant="segmented"')->toContain('data-otp-size="lg"')->toContain('data-otp-autosubmit')
        ->toContain('action="' . route('user-two-factor.confirm') . '"')
        ->toContain('form="two-factor-setup-form"')->toContain('>Activate<')
        ->toContain('href="' . route('user-two-factor.index') . '"')->toContain('>Cancel<')
        // Nothing is claimed about other sessions unless the application passes a notice.
        ->not->toContain('logged out');
});

it('shows a notice only when the application gives one', function (): void {
    view()->share('errors', new Illuminate\Support\ViewErrorBag);

    $html = Blade::render('<x-laranail-authkit-preset::two-factor-setup qr-code-svg="<svg></svg>" secret="ABC" action="/confirm" cancel-url="/back" notice="Other devices will be signed out." />');

    expect($html)->toContain('Other devices will be signed out.')->toContain('role="alert"');
});
