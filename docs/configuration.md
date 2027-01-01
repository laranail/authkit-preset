# Configuration

Everything the preset reads lives under `laranail.authkit-preset`.

## Where the config lives

| | |
|---|---|
| Package default | `config/laranail/authkit-preset.php` inside the package |
| Published to | `config/laranail/authkit-preset.php` in the application |
| Config key | `laranail.authkit-preset` |
| Publish tag | `laranail::authkit-preset-config` |

The key is namespaced because Laravel's config is one flat map underneath. A package claiming a bare
`authkit-preset` key would sit one collision away from any other package, and the failure would be
silent.

## Keys

| Key | Default | What it does |
|---|---|---|
| `stack` | `blade` | The frontend stack to render. Blade is the only one implemented. |
| `features` | see below | Which flows are registered. A feature that is off registers no routes and renders no UI for itself. |
| `guard` | `web` | The guard the preset's routes authenticate against. |
| `prefix.web` | `auth` | Web route prefix — `/auth/login`, `/auth/register`. |
| `route_name_prefix` | `laranail-auth.` | Web route-name prefix. |
| `guards` | `[]` | Additional guard mounts with independent URL/name prefixes. Each registers nobody unless it sets `'registration' => true`. |
| `middleware.web` | `['web']` | Browser middleware. Core config owns API middleware and prefix. |
| `routes.mode` | `package` | `package` registers routes from the package; `published` expects the application to require the published files. |
| `redirects.*` | `/dashboard`, `/` | Where each flow lands. |
| `tailwind_cdn` | `null` | Whether the layout may load Tailwind's browser build from a CDN when no assets are built. Null allows it in `local` and `testing` only. |
| `bot_protection.provider` | `turnstile` | Which captcha provider `laranail/captcha` uses. |

## From AuthKit's chain

`preset()` on `AuthKit::configure()` sets this config from a provider's `register()`. Anything not
named keeps its configured value.

```php
AuthKit::configure()->preset(fn (PresetSetup $preset) => $preset
    ->features(Features::login(), Features::registration(), Features::logout())
    ->prefix('account')
    ->branding(name: 'Acme', primaryColor: '#112233')
    ->template('login', 'auth.sign-in')
    ->redirects(afterLogin: '/home')
    ->codeInput(variant: 'segmented')
    ->rememberFor(60)
    ->throttle('password_update', maxAttempts: 3, perIpMaxAttempts: 6));
```

Also: `stack()`, `guard()`, `routeNames()`, `domain()`, `middleware()`, `usingPublishedRoutes()`,
`botProtection()`, `tailwindCdn()` and `hostCookie()`. `features()` takes the whole list, so a feature
not named is off. A second guard's pages are mounted with [`mount()`](guards.md#inside-authkits-chain).

`template()` renders one page from your own view; the names are the files in the package's
`resources/views/blade/`, and an unknown one throws. In the config file it is the `views` key.

## Features

```php
'features' => [
    \Simtabi\Laranail\AuthKit\Preset\Features::login(),
    \Simtabi\Laranail\AuthKit\Preset\Features::registration(),
    \Simtabi\Laranail\AuthKit\Preset\Features::logout(),
    // updateProfileInformation, updatePasswords, emailVerification,
    // passwordReset, api, passkeys, twoFactorAuthentication, botProtection
],
```

Removing an entry removes that flow's routes and the UI that links to it.

## Environment

| Variable | Maps to |
|---|---|
| `AUTHKIT_PRESET_STACK` | `stack` |
| `AUTHKIT_PRESET_GUARD` | `guard` |
| `AUTHKIT_PRESET_WEB_PREFIX` | `prefix.web` |
| `AUTHKIT_PRESET_ROUTES_MODE` | `routes.mode` |
| `AUTHKIT_PRESET_AFTER_LOGIN` and siblings | `redirects.*` |
| `CAPTCHA_PROVIDER` · `CAPTCHA_SITE_KEY` · `CAPTCHA_SECRET_KEY` | bot protection |

Core settings — the guard the actions use and rate limits — live under
`laranail.authkit`. See the [core's configuration guide](https://github.com/laranail/authkit/blob/main/docs/configuration.md).

## After changing anything

```bash
php artisan config:clear
php artisan route:list
```

Prefixes, guard and route mode all change the actual route surface. Read it back rather than
assuming.

---

[← Docs index](../README.md#documentation)
