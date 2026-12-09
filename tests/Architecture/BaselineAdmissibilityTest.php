<?php

declare(strict_types=1);

namespace Tests\Architecture;

/**
 * A regenerated baseline absorbs whatever is true at the moment it runs, defects included.
 *
 * Copied from laranail/authkit, where it was written after exactly that happened: a file-wide
 * rewrite left a variable undefined, PHP 8 read it as null, the suite stayed green, and
 * `--generate-baseline` wrote the finding into the baseline beside the legitimate entries.
 *
 * So the baseline is not a free-form exemption list. Some findings mean "this type is imprecise",
 * which is what a baseline is for; others mean "this code cannot work as written", which a baseline
 * must never be allowed to hold. This pins the second set.
 *
 * What the baseline holds on purpose, measured when Larastan was added (6 entries):
 *
 *  - `class.missingImplements` on AuthenticationFeature: laranail/enumerator's umbrella
 *    `HasEnumerator` composes `HasTransitions`, which declares `@phpstan-require-implements
 *    Stateful`. The requirement belongs to the enumerator, not to an enum that has no transitions.
 *  - `method.unused` twice in PresetServiceProvider: private methods deprecated in place, which the
 *    preserve rule keeps until their removal is approved.
 *  - `match.alwaysTrue` in AuthPreset::view(): FrontendStack has one case, so the `default` arm is
 *    there for the next stack and cannot be reached today.
 *  - `return.type` on AuthPreset::view(): it is declared `view-string`, which a name built at run
 *    time cannot be proven to be.
 *  - `method.impossibleType` in OptionalSocialButtons: the analysis boots without the optional
 *    laranail/authkit-social-login, so its view looks permanently absent. It is the whole point of
 *    the check that it is sometimes present.
 */
it('admits no finding that means the code cannot work as written', function (): void {
    $path = dirname(__DIR__, 2) . '/phpstan-baseline.neon';

    expect($path)->toBeFile();

    $baseline = file_get_contents($path);
    expect($baseline)->toBeString()->not->toBeEmpty();

    // Non-vacuity. What this guards against is the parser silently matching nothing -- a moved or
    // emptied file, or a baseline format change -- which would satisfy every assertion below by
    // holding nothing. It is deliberately NOT a record of how large the baseline is: the baseline
    // is meant to shrink, and a floor tracking its size would have to be lowered on every
    // improvement. With 6 entries the only floor that stays put is "at least one"; if the baseline
    // is ever emptied, drop the include and this test with it rather than lowering the floor.
    $entries = preg_match_all('/^\h+identifier: /m', $baseline);
    expect($entries)->toBeGreaterThan(0);

    // Stronger than the floor, and self-calibrating: every entry carries both an identifier and a
    // count, so the two tallies must agree. They diverge if the format changes under either regex.
    expect($entries)->toBe(preg_match_all('/^\h+count: /m', $baseline));

    // Each of these means the code is wrong, not merely under-described.
    $inadmissible = [
        'variable.undefined',
        'variable.uninitialized',
        'class.notFound',
        'function.notFound',
        'method.notFound',
        'staticMethod.notFound',
        'constant.notFound',
        'classConstant.notFound',
        'deadCode.unreachable',
        'instanceof.alwaysFalse',
        'booleanNot.alwaysTrue',
        'booleanNot.alwaysFalse',
    ];

    // The list itself must not silently empty out.
    expect($inadmissible)->toHaveCount(12);

    $found = [];
    foreach ($inadmissible as $identifier) {
        if (preg_match('/^\h+identifier: ' . preg_quote($identifier, '/') . '\h*$/m', $baseline) === 1) {
            $found[] = $identifier;
        }
    }

    expect($found)->toBe(
        [],
        'phpstan-baseline.neon holds a finding that means the code cannot work as written: '
        . implode(', ', $found)
        . '. Fix the code; regenerating the baseline over it is how a real defect becomes permanent.',
    );
});
