<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| One mount of the web routes
|--------------------------------------------------------------------------
|
| Required once per configured mount from routes/web.php, which supplies $prefix, $guard and
| wraps this in the route-name prefix. Kept as a single file rather than duplicated per guard so
| a route added for the primary user population cannot be forgotten for the others.
|
| @var string $prefix  URL prefix for this mount, e.g. 'auth' or 'admin/auth'
| @var string $guard   the auth guard these routes protect
|
*/

use Illuminate\Support\Facades\Route;
use Simtabi\Laranail\AuthKit\Preset\Features;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\ValidateCaptcha;
use Laravel\Fortify\Http\Controllers\ConfirmedPasswordStatusController;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\ResolvePasskeyGuard;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\RequireUnlockedSession;
use Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Auth\TwoFactorController;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\RequireTwoFactorEnrolment;
use Laravel\Fortify\Http\Controllers\VerifyEmailController as FortifyVerifyEmailController;
use Laravel\Fortify\Http\Controllers\EmailVerificationNotificationController as FortifyEmailVerificationNotificationController;

// Refuses a session whose account may no longer sign in (AuthKit's `accounts.disabled_attribute`).
// Sign-out and the session lock are left out, as on AuthKit's API: a disabled account can still end
// its own session.
$active = AuthKit::activeMiddleware();

// An additional mount's own, so their redirects stay on this mount.
$auth = AuthPreset::authMiddleware($guard);
$guest = AuthPreset::guestMiddleware($guard);

// The landing page sits outside the prefix, at a bare /dashboard, so it can only belong to one
// mount: a second population registering it again would claim the same URI behind its own guard
// and take the page away from the first. Additional populations land on their own prefixed page.
// A guard that requires a factor gets its pages even where the feature is off.
$twoFactor = Features::enabled(Features::twoFactorAuthentication()) || AuthKit::twoFactorRequired($guard);

Route::middleware([...AuthPreset::webMiddleware(), $auth, $active, RequireUnlockedSession::class, RequireTwoFactorEnrolment::class])
    ->get($isPrimaryMount ? '/dashboard' : $prefix . '/dashboard', fn () => view(AuthPreset::view('dashboard'), ['user' => request()->user()]))
    ->name('dashboard');

Route::prefix($prefix)
    ->middleware([...AuthPreset::webMiddleware(), $guest])
    ->group(function () use ($guard, $twoFactor): void {
        if ($twoFactor) {
            Route::get('/two-factor/challenge', [TwoFactorController::class, 'challenge'])
                ->name('two-factor.challenge');
            Route::post('/two-factor/challenge', [TwoFactorController::class, 'verifyChallenge'])
                ->middleware('throttle:laranail-authkit-preset-two-factor-challenge')
                ->name('two-factor.challenge.verify');
        }

        // AuthKit sends and checks codes for its own guard, so only that guard's mount offers them.
        if (Features::enabled(Features::login()) && AuthKit::passwordlessEnabled() && $guard === config('laranail.authkit.guard', 'web')) {
            Route::get('/login/code', [Auth\PasswordlessLoginController::class, 'create'])->name('login.code');
            Route::post('/login/code', [Auth\PasswordlessLoginController::class, 'store'])
                ->middleware(['throttle:laranail-authkit-passwordless', ValidateCaptcha::class])
                ->name('login.code.send');
            Route::get('/login/code/verify', [Auth\PasswordlessLoginController::class, 'show'])->name('login.code.verify');
            Route::post('/login/code/verify', [Auth\PasswordlessLoginController::class, 'verify'])
                ->middleware('throttle:laranail-authkit-passwordless')
                ->name('login.code.check');
        }

        // An additional mount registers nobody unless its `registration` option says so.
        if (Features::enabled(Features::registration()) && AuthPreset::mountAllowsRegistration($guard)) {
            Route::get('/register', [Auth\RegisterController::class, 'create'])->name('register');
            Route::post('/register', [Auth\RegisterController::class, 'store'])
                ->middleware(['throttle:laranail-authkit-preset-register', ValidateCaptcha::class])
                ->name('register.store');
        }

        if (Features::enabled(Features::login())) {
            Route::get('/login', [Auth\LoginController::class, 'create'])->name('login');
            Route::post('/login', [Auth\LoginController::class, 'store'])
                ->middleware(['throttle:laranail-authkit-preset-login', ValidateCaptcha::class])
                ->name('login.store');
        }

        if (Features::enabled(Features::passwordReset()) && AuthPreset::offersPasswordReset($guard)) {
            Route::get('/forgot-password', [Auth\PasswordResetLinkController::class, 'create'])
                ->name('password.request');

            Route::post('/forgot-password', [Auth\PasswordResetLinkController::class, 'store'])
                ->middleware(['throttle:laranail-authkit-preset-password-email', ValidateCaptcha::class])
                ->name('password.email');

            Route::get('/reset-password/{token}', [Auth\NewPasswordController::class, 'create'])
                ->name('password.reset');

            Route::post('/reset-password', [Auth\NewPasswordController::class, 'store'])
                ->middleware(['throttle:laranail-authkit-preset-password-reset', ValidateCaptcha::class])
                ->name('password.update');
        }
    });

if (Features::enabled(Features::logout())) {
    Route::prefix($prefix)
        ->middleware([...AuthPreset::webMiddleware(), $auth])
        ->group(function (): void {
            Route::post('/logout', Auth\LogoutController::class)->name('logout');
        });
}

if (Features::enabled(Features::updatePasswords())) {
    Route::prefix($prefix)
        ->middleware([...AuthPreset::webMiddleware(), $auth, $active, RequireUnlockedSession::class, RequireTwoFactorEnrolment::class])
        ->group(function (): void {
            Route::get('/user/password', [Auth\UpdatePasswordController::class, 'create'])
                ->name('user-password.edit');

            Route::put('/user/password', [Auth\UpdatePasswordController::class, 'update'])
                ->middleware('throttle:laranail-authkit-preset-password-update')
                ->name('user-password.update');
        });
}

if (Features::enabled(Features::updateProfileInformation())) {
    // Profile changes can start an email change, which changes how the account signs in. A fresh
    // password confirmation is required before showing or changing either, as it is for passkeys,
    // two-factor management and browser sessions.
    Route::prefix($prefix)
        ->middleware([...AuthPreset::webMiddleware(), $auth, $active, RequireUnlockedSession::class, RequireTwoFactorEnrolment::class, AuthPreset::confirmMiddleware($guard)])
        ->group(function (): void {
            Route::get('/user/profile-information', [Auth\UpdateProfileInformationController::class, 'create'])
                ->name('user-profile-information.edit');

            Route::put('/user/profile-information', [Auth\UpdateProfileInformationController::class, 'update'])
                ->middleware('throttle:laranail-authkit-preset-email-change')
                ->name('user-profile-information.update');

            Route::middleware('throttle:laranail-authkit-preset-email-change')->group(function (): void {
                Route::get('/user/email-change/verify', [Auth\EmailChangeController::class, 'show'])->name('user-email-change.verify');
                Route::post('/user/email-change/verify', [Auth\EmailChangeController::class, 'confirm'])->name('user-email-change.confirm');
                Route::post('/user/email-change/resend', [Auth\EmailChangeController::class, 'resend'])->name('user-email-change.resend');
                Route::delete('/user/email-change', [Auth\EmailChangeController::class, 'destroy'])->name('user-email-change.destroy');
            });
        });
}

if ($twoFactor) {
    Route::prefix($prefix)
        ->middleware([...AuthPreset::webMiddleware(), $auth, $active, RequireUnlockedSession::class, RequireTwoFactorEnrolment::class . ':enrolling', AuthPreset::confirmMiddleware($guard)])
        ->group(function (): void {
            Route::get('/user/two-factor', [TwoFactorController::class, 'index'])->name('user-two-factor.index');
            Route::post('/user/two-factor', [TwoFactorController::class, 'begin'])
                ->middleware('throttle:laranail-authkit-preset-two-factor-begin')
                ->name('user-two-factor.begin');
            Route::post('/user/two-factor/confirm', [TwoFactorController::class, 'confirm'])
                ->middleware('throttle:laranail-authkit-preset-two-factor-confirm')
                ->name('user-two-factor.confirm');
            Route::post('/user/two-factor/disable', [TwoFactorController::class, 'disable'])
                ->middleware('throttle:laranail-authkit-preset-two-factor-disable')
                ->name('user-two-factor.disable');
            Route::post('/user/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])
                ->middleware('throttle:laranail-authkit-preset-two-factor-recovery-codes')
                ->name('user-two-factor.recovery-codes');
        });
}

// The form for an onboarding step. It answers 404 until the application declares a step with fields.
// Never behind AuthKit's onboarding middleware, which sends people here.
Route::prefix($prefix)
    ->middleware([...AuthPreset::webMiddleware(), $auth, $active, RequireUnlockedSession::class, RequireTwoFactorEnrolment::class])
    ->group(function (): void {
        Route::get('/onboarding/{step}', [Auth\OnboardingController::class, 'show'])->name('onboarding.show');
        Route::post('/onboarding/{step}', [Auth\OnboardingController::class, 'store'])
            ->middleware('throttle:laranail-authkit-preset-password-update')
            ->name('onboarding.store');
    });

if (Features::enabled(Features::accountLifecycle())) {
    Route::prefix($prefix)
        ->middleware([...AuthPreset::webMiddleware(), $auth, $active, RequireUnlockedSession::class, RequireTwoFactorEnrolment::class, AuthPreset::confirmMiddleware($guard)])
        ->group(function (): void {
            Route::get('/user/account', [Auth\AccountController::class, 'show'])->name('account.show');
            Route::post('/user/account/export', [Auth\AccountController::class, 'export'])
                ->middleware('throttle:laranail-authkit-preset-password-update')
                ->name('account.export');
            Route::delete('/user/account', [Auth\AccountController::class, 'destroy'])
                ->middleware('throttle:laranail-authkit-preset-password-confirmation')
                ->name('account.destroy');
        });
}

if (Features::enabled(Features::passkeys())) {
    Route::prefix($prefix)
        ->middleware([...AuthPreset::webMiddleware(), $auth, $active, RequireUnlockedSession::class, RequireTwoFactorEnrolment::class])
        ->group(function (): void {
            Route::get('/user/passkeys', [Auth\PasskeysController::class, 'index'])
                ->name('user-passkeys.index');
        });
}

if (Features::enabled(Features::emailVerification())) {
    Route::prefix($prefix)
        ->middleware([...AuthPreset::webMiddleware(), $auth, $active])
        ->group(function (): void {
            Route::get('/email/verify', Auth\EmailVerificationPromptController::class)
                ->name('verification.notice');

            Route::get('/email/verify/{id}/{hash}', Auth\VerifyEmailController::class)
                ->middleware(['signed', 'throttle:laranail-authkit-preset-verification'])
                ->name('verification.verify');

            Route::post('/email/verification-notification', [Auth\EmailVerificationNotificationController::class, 'store'])
                ->middleware(['throttle:laranail-authkit-preset-verification'])
                ->name('verification.send');
        });
}

/*
|--------------------------------------------------------------------------
| Endpoints Fortify owns, mounted under this package's prefix
|--------------------------------------------------------------------------
|
| Fortify's own route registration is switched off in PresetServiceProvider, because it mounts
| these at the application root where they escape this package's prefix, captcha and throttle.
| They are re-mounted here rather than reimplemented: the controllers below are Fortify's and
| Laravel Passkeys' own, so no credential or ceremony logic is duplicated -- only the mounting
| point moves.
|
| Passkeys is the one that was actually broken rather than merely misplaced: the management page
| is served from this package under the configured prefix, while the ceremony endpoints it posts
| to sat at the application root, so the two halves of the same feature lived at different paths.
|
*/

if (Features::enabled(Features::emailVerification())) {
    Route::prefix($prefix)
        ->middleware(AuthPreset::webMiddleware())
        ->group(function () use ($auth, $active): void {
            Route::get('/email/verify/{id}/{hash}', FortifyVerifyEmailController::class)
                ->middleware([$auth, $active, 'signed', 'throttle:laranail-authkit-preset-verification'])
                ->name('verification.verify');

            Route::post('/email/verification-notification', [FortifyEmailVerificationNotificationController::class, 'store'])
                ->middleware([$auth, $active, 'throttle:laranail-authkit-preset-verification'])
                ->name('verification.send');
        });
}

Route::prefix($prefix)
    ->middleware([...AuthPreset::webMiddleware(), $auth, $active])
    ->group(function (): void {
        Route::get('/user/confirm-password', [Auth\ConfirmPasswordController::class, 'show'])
            ->name('password.confirm');

        Route::post('/user/confirm-password', [Auth\ConfirmPasswordController::class, 'store'])
            ->middleware('throttle:laranail-authkit-preset-password-confirmation')
            ->name('password.confirm.store');

        // Or with an emailed code, for an account with no password of its own. AuthKit's own
        // limiters: its sending cooldown and daily cap, and its confirmation budget.
        Route::post('/user/confirm-password/code', [Auth\ConfirmPasswordCodeController::class, 'send'])
            ->middleware('throttle:laranail-authkit-one-time-code-send')
            ->name('password.confirm.code');

        Route::post('/user/confirm-password/code/verify', [Auth\ConfirmPasswordCodeController::class, 'store'])
            ->middleware('throttle:laranail-authkit-password-confirmation')
            ->name('password.confirm.code.store');

        Route::get('/user/confirmed-password-status', [ConfirmedPasswordStatusController::class, 'show'])
            ->name('password.confirmation');
    });

// AuthKit's session lock, for a browser. Not behind RequireUnlockedSession: a locked browser must
// reach this page to unlock, and asks for its code here, because the confirmation page's routes would
// only send it back. AuthKit's limiters bound the attempts: a wrong password also counts toward the
// account's sign-in lockout, a wrong code against its code budget.
Route::prefix($prefix)
    ->middleware([...AuthPreset::webMiddleware(), $auth])
    ->group(function (): void {
        Route::get('/user/lock', [Auth\SessionLockController::class, 'show'])
            ->name('user-lock.show');

        Route::middleware('throttle:laranail-authkit-session-lock')->group(function (): void {
            Route::post('/user/lock', [Auth\SessionLockController::class, 'store'])->name('user-lock.store');
            Route::post('/user/unlock', [Auth\SessionLockController::class, 'unlock'])->name('user-lock.unlock');
            Route::post('/user/unlock/code/verify', [Auth\SessionLockController::class, 'unlockWithCode'])->name('user-lock.code.unlock');
        });

        Route::post('/user/unlock/code', [Auth\ConfirmPasswordCodeController::class, 'send'])
            ->middleware('throttle:laranail-authkit-one-time-code-send')
            ->name('user-lock.code');
    });

// The browsers signed in to this account. Behind a fresh password confirmation, as managing two-factor
// is: a hijacked session must not be able to sign its owner's other browsers out of the way.
Route::prefix($prefix)
    ->middleware([...AuthPreset::webMiddleware(), $auth, $active, RequireUnlockedSession::class, RequireTwoFactorEnrolment::class, AuthPreset::confirmMiddleware($guard)])
    ->group(function (): void {
        Route::get('/user/sessions', [Auth\BrowserSessionsController::class, 'index'])
            ->name('user-sessions.index');

        Route::delete('/user/sessions', [Auth\BrowserSessionsController::class, 'destroy'])
            ->middleware('throttle:laranail-authkit-session-management')
            ->name('user-sessions.destroy');

        Route::delete('/user/sessions/others', [Auth\BrowserSessionsController::class, 'destroyOthers'])
            ->middleware('throttle:laranail-authkit-session-management')
            ->name('user-sessions.others.destroy');

        Route::delete('/user/sessions/all', [Auth\BrowserSessionsController::class, 'destroyAll'])
            ->middleware('throttle:laranail-authkit-session-management')
            ->name('user-sessions.all.destroy');
    });

if (Features::enabled(Features::passkeys())) {
    Route::prefix($prefix)
        ->middleware([...AuthPreset::webMiddleware(), $guest, ResolvePasskeyGuard::class, 'throttle:laranail-authkit-preset-passkey'])
        ->group(function (): void {
            Route::get('/passkeys/login/options', [Auth\PasskeyLoginController::class, 'index'])
                ->name('passkey.login-options');

            Route::post('/passkeys/login', [Auth\PasskeyLoginController::class, 'store'])
                ->name('passkey.login');
        });

    // The confirmation ceremony is how a user satisfies password.confirm with a passkey, so it
    // cannot itself sit behind password.confirm.
    Route::prefix($prefix)
        ->middleware([...AuthPreset::webMiddleware(), $auth, $active, ResolvePasskeyGuard::class, 'throttle:laranail-authkit-preset-passkey'])
        ->group(function (): void {
            Route::get('/passkeys/confirm/options', [Auth\PasskeyConfirmationController::class, 'index'])
                ->name('passkey.confirm-options');

            Route::post('/passkeys/confirm', [Auth\PasskeyConfirmationController::class, 'store'])
                ->name('passkey.confirm');
        });

    // Managing passkeys re-authenticates, mirroring Fortify: adding or deleting a credential is
    // a change to how the account can be signed into, so a hijacked session must not be enough.
    // The toggle is Fortify's own, so an application that has already turned it off keeps that.
    Route::prefix($prefix)
        ->middleware(array_values(array_filter([
            ...AuthPreset::webMiddleware(),
            $auth,
            $active,
            ResolvePasskeyGuard::class,
            RequireUnlockedSession::class,
            RequireTwoFactorEnrolment::class,
            config('fortify-options.passkeys.confirmPassword', true) ? AuthPreset::confirmMiddleware($guard) : null,
            'throttle:laranail-authkit-preset-passkey',
        ])))
        ->group(function (): void {
            Route::get('/user/passkeys/options', [Auth\PasskeyRegistrationController::class, 'index'])
                ->name('passkey.registration-options');

            Route::post('/user/passkeys', [Auth\PasskeyRegistrationController::class, 'store'])
                ->name('passkey.store');

            Route::delete('/user/passkeys/{passkey}', [Auth\PasskeyRegistrationController::class, 'destroy'])
                ->name('passkey.destroy');
        });
}
