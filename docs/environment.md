# Environment variables

These names are read by this package's shipped configuration. Set deployment values in the host
application's environment; do not edit files under `vendor/`. Defaults and corresponding config
keys are explained in [Configuration](configuration.md).

| Variable |
| --- |
| `AUTHKIT_PRESET_STACK` |
| `AUTHKIT_PRESET_ROUTES_MODE` |
| `AUTHKIT_PRESET_GUARD` |
| `AUTHKIT_PRESET_ROUTE_NAME_PREFIX` |
| `AUTHKIT_PRESET_WEB_PREFIX` |
| `AUTHKIT_PRESET_AJAX` |
| `AUTHKIT_PRESET_DOMAIN` |
| `AUTHKIT_PRESET_REMEMBER_MINUTES` | unset (Laravel: 400 days) | How long "remember me" lasts. The installer writes `43200` (30 days). |
| `AUTHKIT_PRESET_HOST_COOKIE` | `false` | Name the session cookie `__Host-…` where valid. The installer writes `true`. |
| `CAPTCHA_PROVIDER` |
| `AUTHKIT_PRESET_AFTER_LOGIN` |
| `AUTHKIT_PRESET_AFTER_REGISTRATION` |
| `AUTHKIT_PRESET_AFTER_LOGOUT` |
| `AUTHKIT_PRESET_BRAND_NAME` |
| `AUTHKIT_PRESET_BRAND_LOGO_URL` |
| `AUTHKIT_PRESET_BRAND_FAVICON_URL` |
| `AUTHKIT_PRESET_BRAND_PRIMARY_COLOR` |
| `AUTHKIT_PRESET_BRAND_HOVER_COLOR` |
| `AUTHKIT_PRESET_CODE_INPUT` |
| `AUTHKIT_PRESET_CODE_ENGINE` |
| `AUTHKIT_PRESET_TAILWIND_CDN` |

## Apply changes

```bash
php artisan config:clear
php artisan route:list
```

Check the configured route prefix and guard, then rebuild the configuration cache as part of your
deployment. Never commit filled provider-secret or signing-key variables. A variable mentioned by
a different package does not configure this package unless explicitly mapped here.

## Session defaults the installer writes

The installer adds these where an env file has no value of its own, and never replaces one:

| Variable | Value | Effect |
| --- | --- | --- |
| `SESSION_LIFETIME` | `60` | Laravel's inactivity timeout, in minutes. A new Laravel app already sets `120`: an interactive install asks to replace it, otherwise change it by hand. |
| `AUTHKIT_SESSIONS_ABSOLUTE_LIFETIME_MINUTES` | `1440` | A session ends a day after sign-in, however busy. Needs the `authkit_session_states` table. |
| `AUTHKIT_PRESET_REMEMBER_MINUTES` | `43200` | "Remember me" lasts 30 days, on every mount guard without its own `remember`. |
| `AUTHKIT_PRESET_HOST_COOKIE` | `true` | `__Host-` session cookie, only when Secure, `Path=/` and no `SESSION_DOMAIN`. |

Renaming the session cookie signs every signed-in user out once. A script or proxy rule that reads
the old cookie name needs the new one.

The absolute lifetime applies to requests through AuthKit's session lock: the preset's own pages,
and application routes with the `laranail-authkit-unlocked` middleware. Add it to every signed-in
route. A "remember me" cookie can start a new session after one ends; leave the checkbox out where
every sign-in must be fresh.

---

[← Docs index](../README.md#documentation)
