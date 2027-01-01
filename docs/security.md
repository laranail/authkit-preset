# Security

The preset supplies authentication routes, not application authorization. Use HTTPS, secure session cookies, CSRF protection, trusted hosts/proxies, a working mail transport, and application middleware such as `auth`, `verified`, or Sanctum abilities on protected application pages. The package `/dashboard` demonstrates an authenticated route only; it is not a safe authorization boundary for an application.

## Package controls

- `AUTHKIT_PRESET_GUARD` must identify the intended user provider; verify the provider/model relationship before enabling registration, session login, or profile changes.
- Guest web login, registration, and password-reset submissions have `throttle:10,1`; verification actions use `throttle:6,1`; the API group defaults to `throttle:60,1`. Auth Kit adds a separate credential limiter for login.
- Signed-in credential checks use vendor-scoped named limiters with independent counters per endpoint, keyed both per account and per client IP: password confirmation, password update, two-factor enrollment, confirmation, disabling, recovery-code regeneration, and the sign-in challenge. Budgets live under `laranail.authkit-preset.throttles` in the published config. A wrong current password and a wrong TOTP or recovery code also count toward Auth Kit's account lockout on these routes, and a locked account cannot confirm or change its password here until the lock ends or the password is reset. Applications that published the route files keep their old `throttle` middleware until they republish them.
- A disabled account (AuthKit's `accounts.disabled_attribute`, or your own `AccountStatusInterface`) cannot sign in by password, two-factor or passkey, and a session it already had gets `403` on every signed-in page except sign-out and the session lock. Applications that published the route files must republish them, or add `laranail-authkit-active` to their copies. Routes of your own need the middleware too.
- Build your assets for production. The CDN fallback for unbuilt assets runs a third party's script on the password pages, so it is on only in `local` and `testing` unless `tailwind_cdn` says otherwise.
- An additional guard mount registers nobody unless it sets `'registration' => true`. See [route configuration](route-configuration.md#more-than-one-user-population).
- `Features::botProtection()` validates CAPTCHA server-side on guest web submissions, but not API routes. See [bot protection](bot-protection.md).
- Signed-in pages follow AuthKit's session lock and absolute lifetime: a locked browser must unlock before going on, and an ended one is signed out. Signing a device out needs a fresh password confirmation and cycles the remember-me token. See [sessions](sessions.md).
- Successful web login regenerates the session; web logout invalidates it and regenerates the CSRF token. Password resets and updates revoke personal tokens when the model supports them. Profile and email-change pages and submissions need a fresh password confirmation. With more than one guard mount, a confirmation counts only for the guard and account that gave it, and one recorded by a route outside the mounts counts on the primary mount only.
- When using the optional social package, treat provider credentials and linked-account records as sensitive. Follow its verified-email linking rules in the [social login guide](https://github.com/laranail/authkit-social-login/blob/main/docs/social-login.md).

## Deployment review

Set the correct web/API prefixes before registering OAuth callbacks, and check the actual routes and middleware after every feature or route-mode change. Treat bearer tokens as secrets: return them only over TLS, do not log them, and revoke them with the API logout route. Confirm the public host, signed URLs, and mail links for password reset and verification. Passkeys require a matching relying-party ID, origin, and TLS configuration.

Review authkit's [security guidance](https://github.com/laranail/authkit/blob/main/docs/security.md) for the underlying action behavior, token revocation, and passkey requirements.

---

[← Docs index](../README.md#documentation)
