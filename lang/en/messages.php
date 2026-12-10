<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| laranail/authkit-preset — user-facing strings
|--------------------------------------------------------------------------
|
| Referenced as laranail/authkit-preset::messages.*, matching the package's
| view namespace. Publish with:
|
|     php artisan vendor:publish --tag=laranail::authkit-preset-translations
|
| Published files land in lang/vendor/laranail/authkit-preset, which is where
| Laravel looks for overrides of this namespace.
|
*/

return [

    'login' => [
        'title'      => 'Sign in to your account',
        'no_account' => "Don't have an account?",
        'register'   => 'Register',
        'email'      => 'Email address',
        // Shown instead of `email` when more than one login identifier is configured. An
        // application that configures something narrower -- usernames only -- publishes these
        // translations and says so there; the package cannot name a set it does not choose.
        'identifier'             => 'Email or username',
        'email_placeholder'      => 'you@example.com',
        'identifier_placeholder' => 'you@example.com or yourname',
        'password'               => 'Password',
        'remember'               => 'Remember me',
        'forgot'                 => 'Forgot password?',
        'submit'                 => 'Sign in',
        'passkey'                => 'Sign in with a passkey',
        'failed'                 => 'Invalid credentials.',
        'throttled'              => 'Too many attempts.',
    ],

    'register' => [
        'title'            => 'Create your account',
        'have_account'     => 'Already have an account?',
        'sign_in'          => 'Sign in',
        'name'             => 'Full name',
        'name_optional'    => 'Full name (optional)',
        'email'            => 'Email address',
        'password'         => 'Password',
        'confirm_password' => 'Confirm password',
        'submit'           => 'Create account',
    ],

    'registration_closed' => 'Registration is closed.',

    'password_confirmation' => [
        'title'       => 'Confirm your password',
        'intro'       => 'For your security, confirm your password before changing authentication settings.',
        'password'    => 'Password',
        'submit'      => 'Confirm password',
        'code_title'  => 'No password, or not to hand?',
        'code_intro'  => 'We can email a code to your address instead.',
        'send_code'   => 'Email me a code',
        'code_sent'   => 'We sent a code to :destination.',
        'code'        => 'Code',
        'submit_code' => 'Confirm with code',
    ],

    'password_hint' => [
        'length'     => 'At least :min characters. A phrase of a few words works well.',
        'mixed_case' => 'Upper and lower case letters.',
        'letters'    => 'At least one letter.',
        'numbers'    => 'At least one number.',
        'symbols'    => 'At least one symbol.',
        'breached'   => 'Not a password exposed in a known data breach.',
    ],

    'passwords' => [
        'forgot_title'  => 'Reset your password',
        'forgot_intro'  => 'Tell us the address on your account and we will send a reset link.',
        'forgot_submit' => 'Email password reset link',
        'reset_title'   => 'Set a new password',
        'reset_submit'  => 'Reset password',
        'update_title'  => 'Update your password',
        'update_intro'  => 'Choose a new password for your account.',
        'current'       => 'Current password',
        'new'           => 'New password',
        'confirm'       => 'Confirm new password',
        'update_submit' => 'Update password',
    ],

    'profile' => [
        'title'  => 'Update your profile',
        'intro'  => 'Keep your account information up to date.',
        'name'   => 'Name',
        'email'  => 'Email address',
        'submit' => 'Save',
    ],

    'email_change' => [
        'help'          => 'Your current address stays active until you verify the new address.',
        'pending'       => 'Verification is pending for :email.',
        'expires'       => 'This link expires at :time.',
        'resend'        => 'Resend verification link',
        'cancel'        => 'Cancel email change',
        'sent'          => 'A verification link has been sent to your new address.',
        'cancelled'     => 'Your pending email change has been cancelled.',
        'changed'       => 'Your email address has been changed and verified.',
        'confirm_title' => 'Verify your new email address',
        'confirm_intro' => 'Confirm the change to :email. Your current address stays active until you confirm.',
        'confirm'       => 'Confirm email change',
        'invalid'       => 'This email change is unavailable or expired. Request a new link from your profile.',
        'back'          => 'Back to profile',
        'saved'         => 'Your profile has been saved.',
    ],

    'verification' => [
        'title'  => 'Verify your email',
        'intro'  => 'We sent a verification link to your address. Follow it to finish setting up your account.',
        'resend' => 'Resend verification email',
        'sent'   => 'A new verification link has been sent.',
        'logout' => 'Sign out',
    ],

    'passkeys' => [
        'title'      => 'Manage your passkeys',
        'intro'      => 'Use a passkey to sign in without a password.',
        'add_title'  => 'Add a passkey',
        'add_intro'  => 'Choose a name and confirm your password to register a new passkey.',
        'name'       => 'Passkey name',
        'current'    => 'Current password',
        'register'   => 'Register a passkey',
        'registered' => 'Registered passkeys',
        'none'       => 'No passkeys registered yet.',
        'added'      => 'Added :date',
        'remove'     => 'Remove',
        'created'    => 'Passkey registered successfully.',
    ],

    'dashboard' => [
        'title'    => 'Dashboard',
        'welcome'  => 'Welcome back, :name.',
        'profile'  => 'Profile',
        'passkeys' => 'Passkeys',
        'logout'   => 'Sign out',
    ],

];
