# Route configuration

The service provider loads `routes/web.php` only while `laranail.authkit-preset.routes.mode` is `package` (the default). Web URLs use `AUTHKIT_PRESET_WEB_PREFIX=auth`; API URLs ship from `laranail/authkit` and use `AUTHKIT_API_PREFIX=api/auth`. Prefixes do not include a leading slash in configuration, though the resulting URLs do. After changing either one, update frontend links, OAuth provider callback URLs, API client configuration, and tests.

## Route mode

Set `AUTHKIT_PRESET_ROUTES_MODE=published` only after publishing the routes and loading `routes/laranail-authkit-preset-web.php` from the application's route bootstrap. In published mode the package intentionally does not load its web route file; forgetting the application `require` produces no preset routes. This mode is the appropriate place to change controllers, middleware, names, or authorization policy.

## Guards and middleware

Guest web pages use the configured `web` middleware list plus `guest:<AUTHKIT_PRESET_GUARD>`. Logout, profile, password update, passkey management, verification prompt, and verification actions use the same web middleware plus `auth:<guard>`; profile and email-change routes also require `password.confirm`. API routes ship from `laranail/authkit` and use `laranail.authkit.api.middleware` (`api`, `throttle:60,1` by default); protected API account routes use the configured token guards (`sanctum` by default).

The package also registers `GET /dashboard`, independent of the web prefix, with the web middleware and `auth:<guard>`. It is a basic authenticated view and not a substitute for application authorization; replace or remove it when it does not suit the application.

## More than one user population

The web routes are mounted once per configured population, so an application with staff on an
`admin` guard alongside customers on `web` gets both sets:

```php
// config/laranail/authkit-preset.php
'guards' => [
    'admin' => ['prefix' => 'admin/auth', 'name' => 'admin.'],
],
```

Both keys are optional and default to `<guard>/<web prefix>` and `<guard>.`. The guard must exist in
`config/auth.php`. Every mount requires the same route file rather than duplicating it, so a route
added for one population cannot be forgotten for the others.

On every mount, password confirmation, logout, registration (where allowed) and the passkey ceremonies use that
mount's guard and its provider's model. `password.confirm` on an additional mount redirects to that
mount's own confirmation page.

**An additional population registers nobody unless it opts in.** The primary mount registers as
`Features::registration()` and AuthKit's registration policy say. An additional mount also needs
`'registration' => true` (the boolean, nothing else):

```php
'guards' => [
    'partner' => ['prefix' => 'partner/auth', 'name' => 'partner.', 'registration' => true],
],
```

Without it the mount has no `register` or `register.store` route, its sign-in page shows no link,
and the registration policy refuses any account created on its URLs, including a first sign-in with
an identity provider through authkit-social-login and a published copy of the old route files. The
preset wraps the bound `RegistrationPolicyInterface`, your own included, and only ever narrows it.
Code of yours that creates accounts outside these mounts is not affected.

With more than one mount, a password confirmation counts only for the guard and account that gave
it. The package adds a middleware to the `web` group that stamps each confirmation made on a mounted
route and hides one stamped for someone else, so moving between populations asks for the password
again. A confirmation recorded by a route outside the mounts carries no stamp and counts on every mount,
as it did before. Your
own routes behind `password.confirm`, and packages that read the timestamp outside the mounts, still
see Laravel's single session value.

A signed-out visitor of an additional mount goes to that mount's login page. Password reset on it
uses its own population: the broker its `passwords` option names, else Fortify's when it shares the
primary guard's provider, else the first broker in `auth.passwords` for its provider. With none, the
mount offers no reset. Give each broker its own token table: the rows are keyed by email address.

## Subdomain or path

Every mount sits under a path on any host: `example.com/auth/login`. Give a mount a `domain` to
serve it on that host only, with an empty prefix if you like:

```php
// config/laranail/authkit-preset.php
'domain' => 'auth.example.com',          // AUTHKIT_PRESET_DOMAIN; the primary mount
'prefix' => ['web' => ''],               // auth.example.com/login

'guards' => [
    'admin' => ['domain' => 'admin.example.com', 'prefix' => '', 'name' => 'admin.'],
],
```

A mount may not claim the host of `app.url` unless the primary mount has a domain too.
A domain is a bare host name; route parameters are not supported. Two mounts may not share a host
and prefix, and the application refuses to boot if they do. A mount without a domain answers 404 on
a host another mount claims. An additional mount, with a domain or only a prefix, redirects to its own
dashboard and login page after sign-in, registration, reset and sign-out; its `redirects` option
(`after_login` and so on) overrides that.

Reset and verification links point at a mount that loads the recipient's model, and a mount with a domain
takes its host from config, not from the request. A `createUrlUsing` callback your application
registers wins. Set `TrustProxies` and `TrustHosts` either way.

Passkeys: each mount domain is added to `passkeys.allowed_origins` with `app.url`'s scheme and port.
`passkeys.relying_party_id` (the host of `app.url`) must be that host or a parent of it.

Social sign-in and the REST API do not follow mount domains. Published route files must be
republished to get any of this.

### Choosing, and session cookies

| Layout | Session cookie (`SESSION_DOMAIN`) | Notes |
| --- | --- | --- |
| `example.com/auth/` | unset (host only) | The simplest and safest. Start here. |
| `admin.example.com` for a second population | unset | Each host has its own session, so staff and customer sessions never mix. |
| `auth.example.com` signing in for `example.com` | `.example.com` | Every subdomain can read and set the cookie. Use only when you control all of them. |

A host-only cookie set by `auth.example.com` is not sent to `example.com`, so the third layout needs
the shared cookie. To sign in across domains you do not all control, use a protocol (OAuth or SAML),
not a shared cookie.

Published route files and published views are copies. Republish them (or merge the changes) to get
the per-mount controllers, links and confirmation middleware.

`GET /dashboard` is the exception: it sits outside the prefix at a bare path, so it belongs to the
primary mount only. A second population registering it again would claim the same URI behind its own
guard and take the page away from the first; additional populations get a prefixed dashboard instead.

## Route names

Route names sit in a flat global registry shared with the application and every other package, so
they carry a vendor prefix — `laranail-auth.login`, not `login`. `AUTHKIT_PRESET_ROUTE_NAME_PREFIX`
changes it, and `''` restores bare names.

Scoping them does not break the code that resolves the bare ones. Laravel's own guest redirect calls
`route('login')`, the verified middleware resolves `verification.notice`, and the password-reset and
email-verification notifications build their emailed links from `password.reset` and
`verification.verify`. This package registers a missing-named-route resolver, which the URL generator
consults when a name is **not** found — so every caller keeps working, including third-party code,
and nothing is shadowed: a name that resolves normally never reaches it, so an application's own
`login` route still wins.

The resolver is laranail/package-tools' shared `BareRouteNameAliases`
([route name aliases](https://opensource.simtabi.com/documentation/laranail/package-tools/tools/route-name-aliases)),
installed twice: any bare name maps to the web prefix (`laranail-auth.`), and failing that to the API
prefix (`laranail-auth-api.`), which also serves the API's old `api.*` names — `api.login` resolves
`laranail-auth-api.login`. It chains to any resolver another package installed first. It raises no
deprecation notice, because the bare names are kept on purpose: the framework reads them back, so
there is nothing to migrate away from. A prefix set to `''` installs nothing for that surface.

> `Route::has()` is the exception. It asks the route collection directly and answers `false` for a
> bare name. Code guarding a link with it must ask for the scoped name;
> `AuthPreset::routeName('login')` builds it whatever the prefix is set to.

## Feature gates

Every preset feature gate removes its own routes rather than merely hiding a link. Web route/page gates are: login, registration, logout, password reset, profile updates, password updates, email verification, and passkeys. Social routes are owned by the optional social package and use the preset's mount settings when both packages are installed. Disabling a preset feature after publishing views can leave broken links, so update the view navigation and run `php artisan route:list` for both route modes.

For the exact API surface and response expectations, see [API routes](api-routes.md). To replace route behavior or presentation, see [customization](customization.md).

---

[← Docs index](../README.md#documentation)
