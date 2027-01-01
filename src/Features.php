<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset;

use Simtabi\Laranail\AuthKit\Preset\Enums\AuthenticationFeature;

final class Features
{
    public static function enabled(string $feature): bool
    {
        // @facade-call-exempt: Public static feature API reads the current application configuration at call time.
        return in_array(needle: $feature, haystack: config(key: 'laranail.authkit-preset.features', default: []), strict: true);
    }

    public static function login(): string
    {
        return AuthenticationFeature::LOGIN->value;
    }

    public static function registration(): string
    {
        return AuthenticationFeature::REGISTRATION->value;
    }

    public static function logout(): string
    {
        return AuthenticationFeature::LOGOUT->value;
    }

    public static function api(): string
    {
        return AuthenticationFeature::API->value;
    }

    public static function passwordReset(): string
    {
        return AuthenticationFeature::PASSWORD_RESET->value;
    }

    public static function updateProfileInformation(): string
    {
        return AuthenticationFeature::UPDATE_PROFILE_INFORMATION->value;
    }

    public static function updatePasswords(): string
    {
        return AuthenticationFeature::UPDATE_PASSWORDS->value;
    }

    public static function emailVerification(): string
    {
        return AuthenticationFeature::EMAIL_VERIFICATION->value;
    }

    public static function passkeys(): string
    {
        return AuthenticationFeature::PASSKEYS->value;
    }

    public static function twoFactorAuthentication(): string
    {
        return AuthenticationFeature::TWO_FACTOR_AUTHENTICATION->value;
    }

    /** The page where a person downloads their data or closes their account. Off unless listed. */
    public static function accountLifecycle(): string
    {
        return 'account-lifecycle';
    }

    public static function botProtection(): string
    {
        return AuthenticationFeature::BOT_PROTECTION->value;
    }
}
