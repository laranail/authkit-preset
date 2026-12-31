<?php

declare(strict_types=1);

/**
 * The layout falls back to Tailwind's browser build from a public CDN when the application has no
 * built assets. A third party's script on a password page is for a developer's machine only.
 */
it('loads no third-party script on a password page outside local and testing', function (string $environment): void {
    app()->detectEnvironment(fn (): string => $environment);

    $this->get(route('login'))->assertOk()->assertDontSee('cdn.jsdelivr.net', escape: false);
})->with(['production', 'staging']);

it('keeps the fallback on a developer\'s machine', function (string $environment): void {
    app()->detectEnvironment(fn (): string => $environment);

    $this->get(route('login'))->assertOk()->assertSee('cdn.jsdelivr.net', escape: false);
})->with(['local', 'testing']);

it('loads the fallback elsewhere only when the application asks for it', function (): void {
    app()->detectEnvironment(fn (): string => 'production');
    config(['laranail.authkit-preset.tailwind_cdn' => true]);

    $this->get(route('login'))->assertOk()->assertSee('cdn.jsdelivr.net', escape: false);
});
