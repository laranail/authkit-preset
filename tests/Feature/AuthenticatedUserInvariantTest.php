<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth\PasskeysController;

/*
 * The controllers that read the signed-in user are only ever mounted behind `auth:<guard>`, so the
 * user cannot be null there. A route registered without that middleware is the one way it can be,
 * and it must fail naming the route rather than as a TypeError deep inside a service.
 */
it('refuses to serve an authenticated page on a route registered without authentication', function (): void {
    Route::middleware('web')
        ->get('/misrouted-passkeys', [PasskeysController::class, 'index'])
        ->name('misrouted.passkeys');

    $this->withoutExceptionHandling();

    expect(fn () => $this->get('/misrouted-passkeys'))
        ->toThrow(LogicException::class, 'expected an authenticated user on [misrouted.passkeys]');
});
