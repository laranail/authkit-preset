<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

it('publishes the acceptance suite into the application tests, byte for byte', function (): void {
    $target = base_path('tests/Feature/AuthKit/AuthKitAcceptanceTest.php');
    File::delete($target);

    try {
        $this->artisan('vendor:publish', ['--tag' => 'laranail::authkit-preset-tests'])->assertSuccessful();

        expect($target)->toBeFile()
            ->and(file_get_contents($target))->toBe(file_get_contents(dirname(__DIR__, 2) . '/stubs/tests/Feature/AuthKit/AuthKitAcceptanceTest.php'));
    } finally {
        File::delete($target);
    }
});

it('ships the suite in the package archive', function (): void {
    // export-ignore on stubs/ would publish nothing from an installed package.
    expect(file_get_contents(dirname(__DIR__, 2) . '/.gitattributes'))->not->toContain('/stubs');
});
