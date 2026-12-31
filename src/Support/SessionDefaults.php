<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Support;

use Illuminate\Contracts\Config\Repository;

/**
 * The two session defaults that depend on the rest of an application's configuration, so an
 * `.env` value alone cannot express them: where a `__Host-` cookie name is valid, and which guards
 * need a shorter "remember me". Both are off until `laranail.authkit-preset.session` asks.
 */
final readonly class SessionDefaults
{
    public static function apply(Repository $config): void
    {
        self::prefixSessionCookie($config);
        self::shortenRememberMe($config);
    }

    /**
     * A browser accepts a `__Host-` cookie only when it is Secure, for `/`, and has no Domain.
     * Anywhere else it drops the cookie, and nobody can sign in.
     */
    private static function prefixSessionCookie(Repository $config): void
    {
        $name = $config->get('session.cookie');
        $domain = $config->get('session.domain');

        if (! filter_var($config->get('laranail.authkit-preset.session.host_cookie'), FILTER_VALIDATE_BOOL)
            || $config->get('session.secure') !== true
            || $config->get('session.path') !== '/'
            || ($domain !== null && $domain !== '')
            || ! is_string($name)
            || str_starts_with($name, '__Host-')
            || str_starts_with($name, '__Secure-')) {
            return;
        }

        $config->set('session.cookie', '__Host-' . $name);
    }

    /** Laravel remembers for 400 days unless a guard says otherwise. */
    private static function shortenRememberMe(Repository $config): void
    {
        $minutes = (int) $config->get('laranail.authkit-preset.session.remember_minutes');

        if ($minutes < 1) {
            return;
        }

        foreach (AuthPreset::mounts() as $mount) {
            $guard = $mount['guard'];

            if ($config->get("auth.guards.{$guard}.remember") === null) {
                $config->set("auth.guards.{$guard}.remember", $minutes);
            }
        }
    }
}
