<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| One mount's account area
|--------------------------------------------------------------------------
|
| Required from routes/web.php for a mount whose guard has an account area, inside the same group
| as that mount's sign-in pages, so both are on one host. Every page needs a signed-in, active,
| unlocked account with its second factor enrolled and its email address verified.
|
| The forms here post to these routes or to the older `/user/*` ones, which keep working.
|
| @var string $guard the auth guard these routes protect
|
*/

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\AuthKit\Preset\Features;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Account;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\RequireUnlockedSession;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\RequireTwoFactorEnrolment;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\PreventAuthenticatedPageCaching;

$account = AuthPreset::accountArea($guard);
$confirm = AuthPreset::confirmMiddleware($guard);
$twoFactor = Features::enabled(Features::twoFactorAuthentication()) || AuthKit::twoFactorRequired($guard);

Route::prefix($account['path'])
    ->name('account-area.')
    ->middleware([
        ...AuthPreset::webMiddleware(),
        PreventAuthenticatedPageCaching::class,
        AuthPreset::authMiddleware($guard),
        AuthKit::activeMiddleware(),
        RequireUnlockedSession::class,
        RequireTwoFactorEnrolment::class,
        'verified:' . AuthPreset::routeNameForGuard($guard, 'verification.notice'),
    ])
    ->group(function () use ($confirm, $twoFactor): void {
        Route::get('/', Account\HomeController::class)->name('home');

        if (Features::enabled(Features::updateProfileInformation())) {
            Route::get('/profile', [Account\ProfileController::class, 'edit'])->name('profile');
            Route::put('/profile', [Account\ProfileController::class, 'update'])->middleware('throttle:laranail-authkit-preset-profile-update')->name('profile.update');

            if (AuthPreset::usernamesEnabled()) {
                Route::get('/username', [Account\UsernameController::class, 'edit'])->middleware($confirm)->name('username');
                Route::put('/username', [Account\UsernameController::class, 'update'])->middleware([$confirm, 'throttle:laranail-authkit-preset-profile-update'])->name('username.update');
            }

            Route::get('/email', [Account\EmailController::class, 'edit'])->middleware($confirm)->name('email');
            Route::put('/email', [Account\EmailController::class, 'update'])->middleware([$confirm, 'throttle:laranail-authkit-preset-email-change'])->name('email.update');
            Route::post('/email/resend', [Auth\EmailChangeController::class, 'resend'])->middleware([$confirm, 'throttle:laranail-authkit-preset-email-change'])->name('email.resend');
            Route::delete('/email/pending', [Auth\EmailChangeController::class, 'destroy'])->middleware([$confirm, 'throttle:laranail-authkit-preset-email-change'])->name('email.cancel');
        }

        if (Features::enabled(Features::updatePasswords())) {
            Route::get('/password', [Auth\UpdatePasswordController::class, 'create'])->name('password');
        }

        Route::get('/security', Account\SecurityController::class)->name('security');
        Route::get('/security/sessions', [Auth\BrowserSessionsController::class, 'index'])->middleware($confirm)->name('security.sessions');

        if ($twoFactor) {
            Route::get('/security/two-factor', [Auth\TwoFactorController::class, 'index'])->middleware($confirm)->name('security.two-factor');
        }

        if (Features::enabled(Features::passkeys())) {
            Route::get('/security/passkeys', [Auth\PasskeysController::class, 'index'])->name('security.passkeys');
        }

        if (AuthPreset::securityQuestionsEnabled()) {
            Route::get('/security/questions', [Account\SecurityQuestionsController::class, 'edit'])->middleware($confirm)->name('security.questions');
            Route::put('/security/questions', [Account\SecurityQuestionsController::class, 'update'])->middleware([$confirm, 'throttle:laranail-authkit-preset-profile-update'])->name('security.questions.update');
        }

        if (Features::enabled(Features::accountLifecycle())) {
            Route::get('/data', [Auth\AccountController::class, 'show'])->middleware($confirm)->name('data');
        }
    });
