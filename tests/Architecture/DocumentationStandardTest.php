<?php

declare(strict_types=1);

use Illuminate\Support\ServiceProvider;

/**
 * The documentation standard, enforced.
 *
 * Adapted from laranail/authkit's guard of the same name. A convention nobody enforces is a
 * preference, and this repository proved it: `localization.md` and `getting-started.md` told the
 * reader to publish `laranail::authkit-preset-translations`, a tag that was never registered (the
 * provider registers `-lang`), so the one command offered for overriding the messages published
 * nothing.
 */
function presetDocPages(): array
{
    $docs = dirname(__DIR__, 2) . '/docs';
    $pages = glob($docs . '/*.md');
    $recipes = glob($docs . '/recipes/*.md');

    // Exact counts, not merely "not empty": a glob that stops matching would let every assertion
    // below pass having inspected nothing, and a page added without its README link or footer
    // should be a deliberate edit to these numbers. Recipes are the only subdirectory.
    expect($pages)->toHaveCount(29)
        ->and($recipes)->toHaveCount(1)
        ->and(glob($docs . '/*/*.md'))->toBe($recipes);

    $pages = [...$pages, ...$recipes];

    return $pages;
}

it('ends every documentation page at the index', function (): void {
    // The position the name claims, and exactly once: a footer with prose after it, or a page
    // holding it twice, both fail.
    foreach (presetDocPages() as $page) {
        $contents = rtrim((string) file_get_contents($page));
        $up = basename(dirname($page)) === 'recipes' ? '../../' : '../';
        $footer = "[← Docs index]({$up}README.md#documentation)";

        expect($contents)->toEndWith($footer)
            ->and(substr_count($contents, $footer))->toBe(1, basename($page) . ' must carry the footer once');
    }
});

it('links every documentation page from the README index', function (): void {
    $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/README.md');

    foreach (presetDocPages() as $page) {
        expect($readme)->toContain('](docs/' . explode('/docs/', $page)[1] . ')');
    }
});

it('gives every documentation page exactly one top-level heading', function (): void {
    foreach (presetDocPages() as $page) {
        // Fence-aware: a shell comment in a code block (`# @credential-literal-exempt: ...` in
        // installation.md and getting-started.md) starts with `# ` and is not a heading.
        $inFence = false;
        $h1 = 0;

        foreach (explode("\n", (string) file_get_contents($page)) as $line) {
            if (preg_match('/^\s*(```|~~~)/', $line) === 1) {
                $inFence = ! $inFence;

                continue;
            }

            if (! $inFence && str_starts_with($line, '# ')) {
                $h1++;
            }
        }

        expect($inFence)->toBeFalse(basename($page) . ' has an unclosed code fence')
            ->and($h1)->toBe(1, basename($page) . ' must have exactly one H1');
    }
});

it('documents every environment variable the config reads, and reads every one it documents', function (): void {
    $root = dirname(__DIR__, 2);

    preg_match_all(
        "/env\(\s*(?:key:\s*)?'([A-Z][A-Z0-9_]+)'/",
        (string) file_get_contents($root . '/config/laranail/authkit-preset.php'),
        $inConfig,
    );

    $documented = [];
    foreach ([...presetDocPages(), $root . '/README.md'] as $page) {
        preg_match_all('/\b([A-Z][A-Z0-9]*_[A-Z0-9_]+)\b/', (string) file_get_contents($page), $found);
        $documented = [...$documented, ...$found[1]];
    }

    $inConfig = array_values(array_unique($inConfig[1]));
    $documented = array_values(array_unique($documented));

    // Non-vacuity, as a count: a regex that stopped matching would empty both differences and pass.
    expect($inConfig)->toHaveCount(21);

    expect(array_values(array_diff($inConfig, $documented)))->toBe([], 'read by config, undocumented');

    // The reverse direction is scoped to this package's own prefix. The pages also name the
    // captcha package's and the core's variables (CAPTCHA_SITE_KEY, AUTHKIT_API_PREFIX), which this
    // config does not read and should not.
    $ours = array_filter($documented, fn (string $name): bool => str_starts_with($name, 'AUTHKIT_PRESET_'));
    expect(array_values(array_diff($ours, $inConfig)))->toBe([], 'documented, not read by config');
});

it('documents only publish tags the provider registers, and every one it registers', function (): void {
    $root = dirname(__DIR__, 2);

    // Read from the live registry on the booted application, never a hand-written list.
    $registered = array_values(array_filter(
        ServiceProvider::publishableGroups(),
        fn (string $tag): bool => str_starts_with($tag, 'laranail::authkit-preset-'),
    ));
    expect($registered)->toHaveCount(6);

    $documented = [];
    foreach ([...presetDocPages(), $root . '/README.md'] as $page) {
        preg_match_all('/--tag=(laranail::authkit-preset-[a-z-]+)/', (string) file_get_contents($page), $found);
        $documented = [...$documented, ...$found[1]];
    }
    $documented = array_values(array_unique($documented));

    expect($documented)->not->toBeEmpty();
    expect(array_values(array_diff($documented, $registered)))->toBe([], 'documented, not registered');
    expect(array_values(array_diff($registered, $documented)))->toBe([], 'registered, never documented');
});
