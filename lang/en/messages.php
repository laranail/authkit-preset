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

    'session_lock' => [
        'title'       => 'This session is locked',
        'intro'       => 'You are still signed in. Enter your password to carry on where you left off.',
        'password'    => 'Password',
        'submit'      => 'Unlock',
        'code_title'  => 'No password, or not to hand?',
        'code_intro'  => 'We can email a code to your address instead.',
        'send_code'   => 'Email me a code',
        'code_sent'   => 'We sent a code to :destination.',
        'code'        => 'Code',
        'submit_code' => 'Unlock with code',
        'sign_out'    => 'Sign out instead',
    ],

    'devices' => [
        'title'               => 'Signed-in devices',
        'intro'               => 'The browsers signed in to your account. Sign out any you do not recognise.',
        'unsupported'         => 'Signed-in devices can only be listed when sessions are stored in the database.',
        'this_device'         => 'This device',
        'last_active'         => 'Last active :time',
        'unknown_browser'     => 'Unknown browser',
        'unknown_address'     => 'Unknown address',
        'select'              => 'Select this device',
        'sign_out'            => 'Sign out',
        'sign_out_selected'   => 'Sign out the selected devices',
        'only_this'           => 'No other device is signed in.',
        'sign_out_others'     => 'Sign out all other devices',
        'sign_out_everywhere' => 'Sign out everywhere, including here',
        'signed_out'          => '{0} Nothing was signed out: that device had already signed out.|{1} Signed out 1 device.|[2,*] Signed out :count devices.',
    ],

    'dashboard' => [
        'title'    => 'Dashboard',
        'welcome'  => 'Welcome back, :name.',
        'profile'  => 'Profile',
        'passkeys' => 'Passkeys',
        'devices'  => 'Devices',
        'lock'     => 'Lock',
        'logout'   => 'Sign out',
    ],

    'passwordless' => [
        'offer'        => 'Email me a sign-in code',
        'title'        => 'Sign in with a code',
        'send'         => 'Send code',
        'sent'         => 'If that account exists, a code is on its way.',
        'code'         => 'Your code',
        'submit'       => 'Sign in',
        'again'        => 'Send another code',
        'use_password' => 'Use a password instead',
    ],
    'onboarding' => [
        'submit' => 'Continue',
    ],

    'account' => [
        'title'        => 'Your account',
        'export_title' => 'Your data',
        'export_help'  => 'Download the data held about your account as a JSON file.',
        'export'       => 'Download my data',
        'close_title'  => 'Close account',
        'close_help'   => 'This deletes your account and signs you out. It cannot be undone.',
        'password'     => 'Your password',
        'close'        => 'Close my account',
        'closed'       => 'Your account is closed.',
    ],

    'account_area' => [
        'link'            => 'Account',
        'nav'             => 'Account sections',
        'profile'         => 'Profile',
        'email'           => 'Email',
        'password'        => 'Password',
        'security'        => 'Security',
        'data'            => 'Data',
        'name'            => 'Name',
        'first_name'      => 'First name',
        'last_name'       => 'Last name',
        'username'        => 'Username',
        'username_none'   => 'No username yet.',
        'username_change' => 'Change username',
        'username_saved'  => 'Your username has been saved.',
        'email_current'   => 'Your address is :email.',
        'email_new'       => 'New email address',
        'two_factor'      => 'Two-factor authentication',
        'passkeys'        => 'Passkeys',
        'sessions'        => 'Signed-in devices',

        'security_questions'       => 'Security questions',
        'security_questions_help'  => 'Choose :count questions. Saving replaces any answers you gave before.',
        'security_questions_saved' => 'Your answers have been saved.',
        'question'                 => 'Question :number',
        'question_choose'          => 'Choose a question',
        'answer'                   => 'Answer :number',
    ],

    'ajax' => [
        'failed'    => 'Something went wrong. Please try again.',
        'throttled' => 'Too many attempts. Please wait a moment and try again.',
        'expired'   => 'Your session expired. Reload the page and try again.',
        'offline'   => 'Could not reach the server. Check your connection and try again.',
        'dismiss'   => 'Dismiss',
    ],

];
