<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\File;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

/**
 * The code fields run on laranail/otp's input component, in the variant the application picks.
 * Grouped (123 456) is the default; segmented, single and masked are one setting away. The
 * challenge page keeps its plain field, because it takes a recovery code of up to 21 characters.
 */
beforeEach(function (): void {
    $this->user = User::factory()->create();
});

function codeFormPage(): string
{
    return test()->actingAs(test()->user)
        ->withSession(['status' => 'confirm-code-sent'])
        ->get(route('password.confirm'))
        ->assertOk()
        ->getContent();
}

it('shows the emailed-code field as grouped 3 + 3 by default', function (): void {
    expect(AuthPreset::codeInputVariant())->toBe('grouped');

    $html = codeFormPage();

    expect($html)
        ->toContain('data-otp-input')
        ->toContain('data-otp-variant="grouped"')
        ->toContain('data-otp-groups="3"')
        ->toContain('name="code"')
        ->toContain('autocomplete="one-time-code"');
});

it('takes every variant otp ships', function (string $variant): void {
    config()->set('laranail.authkit-preset.code_input.variant', $variant);

    expect(AuthPreset::codeInputVariant())->toBe($variant)
        ->and(codeFormPage())->toContain('data-otp-variant="' . $variant . '"');
})->with(['grouped', 'segmented', 'single', 'masked']);

it('refuses a variant otp does not know, instead of rendering a field with no look', function (): void {
    config()->set('laranail.authkit-preset.code_input.variant', 'circles');

    AuthPreset::codeInputVariant();
})->throws(InvalidArgumentException::class, 'circles');

it('keeps the one-field submit working without JavaScript', function (): void {
    expect(codeFormPage())
        ->toMatch('/<input[^>]*data-otp-field[^>]*name="code"|<input[^>]*name="code"[^>]*data-otp-field/')
        ->toContain('required');
});

it('links otp\'s stylesheet and script only once they are published', function (): void {
    $directory = public_path('vendor/laranail/otp');
    File::deleteDirectory($directory);

    $this->actingAs($this->user)->get(route('password.confirm'))
        ->assertOk()
        ->assertDontSee('vendor/laranail/otp/js/otp.js', escape: false);

    File::ensureDirectoryExists($directory . '/css');
    File::ensureDirectoryExists($directory . '/js');
    File::put($directory . '/css/otp.css', '');
    File::put($directory . '/js/otp.js', '');

    try {
        $this->actingAs($this->user)->get(route('password.confirm'))
            ->assertOk()
            ->assertSee('vendor/laranail/otp/css/otp.css', escape: false)
            ->assertSee('vendor/laranail/otp/js/otp.js', escape: false);
    } finally {
        File::deleteDirectory($directory);
    }
});

it('leaves the sign-in challenge as a plain field that takes a recovery code', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/views/blade/two-factor-challenge.blade.php');

    expect($source)->not->toContain('laranail-otp::')
        ->and($source)->toContain('maxlength="21"');
});

it('uses the preset code-input component on every page that asks for a six-digit code', function (): void {
    // Authenticator setup is its own component now, which the page delegates to.
    $pages = ['session-locked' => 'blade/session-locked', 'confirm-password' => 'blade/confirm-password', 'two-factor-setup' => 'components/two-factor-setup'];
    $views = dirname(__DIR__, 2) . '/resources/views';

    expect($pages)->toHaveCount(3);

    foreach ($pages as $page => $file) {
        $source = (string) file_get_contents($views . '/' . $file . '.blade.php');

        expect($source)
            ->toContain('<x-laranail-authkit-preset::code-input')
            ->not->toContain('<x-laranail-otp::input');
    }

    expect((string) file_get_contents($views . '/blade/two-factor-setup.blade.php'))
        ->toContain('<x-laranail-authkit-preset::two-factor-setup');
});

it('wraps otp\'s field, so the preset adds a look and no markup of its own', function (): void {
    $html = codeFormPage();

    expect($html)
        ->toContain('class="otp-field"')
        ->toContain('data-otp-input')
        ->toContain('otp-input mt-2');
});

it('runs on otp\'s vanilla engine by default and on Alpine when asked', function (): void {
    expect(AuthPreset::codeInputEngine())->toBe('vanilla')
        ->and(codeFormPage())->toContain('data-otp-input')->not->toContain('x-data="laranailOtp(');

    config()->set('laranail.authkit-preset.code_input.engine', 'alpine');

    expect(AuthPreset::codeInputEngine())->toBe('alpine')
        ->and(codeFormPage())->toContain('x-data="laranailOtp(')->not->toContain('data-otp-input');
});

it('refuses an engine otp does not ship', function (): void {
    config()->set('laranail.authkit-preset.code_input.engine', 'react');

    AuthPreset::codeInputEngine();
})->throws(InvalidArgumentException::class, 'react');

it('loads otp\'s assets through otp\'s own components, not hand-written tags', function (): void {
    $layout = (string) file_get_contents(dirname(__DIR__, 2) . '/resources/views/components/layout.blade.php');

    expect($layout)
        ->toContain('<x-laranail-otp::styles')
        ->toContain('<x-laranail-otp::scripts')
        ->not->toContain('vendor/laranail/otp');
});
