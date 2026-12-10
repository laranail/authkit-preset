<?php

declare(strict_types=1);
use Tests\TestCase;

uses(TestCase::class, Illuminate\Foundation\Testing\LazilyRefreshDatabase::class)->in('Feature', 'Unit', 'Architecture');

/**
 * Give `users` the `two_factor_method` column when the installed authkit has not.
 *
 * Since authkit hands the migrator its own migrations, the column arrives with the schema; an
 * authkit from before that needs it added here. Either way the tests see the same table.
 */
function ensureTwoFactorMethodColumn(): void
{
    if (Illuminate\Support\Facades\Schema::hasColumn('users', 'two_factor_method')) {
        return;
    }

    Illuminate\Support\Facades\Schema::table('users', function (Illuminate\Database\Schema\Blueprint $table): void {
        $table->string('two_factor_method')->default('none');
    });
}
