<?php

declare(strict_types=1);

/**
 * AuthKit binds each of its services behind an interface so an application can decorate it. A
 * controller here that types the class instead receives the undecorated object, and the
 * application's decorator silently misses every browser flow this package ships.
 */
it('types AuthKit services by their interfaces, never their classes', function (): void {
    $files = array_filter(
        iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/src'))),
        static fn (SplFileInfo $file): bool => $file->getExtension() === 'php',
    );

    // Assert the size of what was inspected: a path that stops resolving must fail, not report clean.
    expect(count($files))->toBeGreaterThanOrEqual(25);

    $services = 'AccountLockout|BrowserSessionService|EmailChange|LoginRiskAssessor|OneTimeCodeLimits|OneTimeCodes'
        . '|SecurityNotices|Turnstile|TwoFactorAuthentication|TwoFactorChallenges|UserValidationService';
    $offenders = [];

    foreach ($files as $file) {
        foreach (file($file->getPathname()) as $number => $line) {
            // A contextual binding names the class on purpose: it configures how the class is built,
            // which still applies when the interface resolves to it.
            if (str_contains($line, '->when(')) {
                continue;
            }

            if (preg_match('/AuthKit\\\\Services\\\\(' . $services . ')\b/', $line) === 1) {
                $offenders[] = $file->getFilename() . ':' . ($number + 1) . ' ' . trim($line);
            }
        }
    }

    expect($offenders)->toBe([]);
});
