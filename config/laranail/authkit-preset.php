<?php

declare(strict_types=1);
use Simtabi\Laranail\AuthKit\Preset\Features;

return [

    /*
    |--------------------------------------------------------------------------
    | Frontend Stack
    |--------------------------------------------------------------------------
    |
    | The frontend stack to scaffold. Blade is currently supported.
    |
    */

    'stack' => env(key: 'AUTHKIT_PRESET_STACK', default: 'blade'),

    /*
    |--------------------------------------------------------------------------
    | Features
    |--------------------------------------------------------------------------
    |
    | Toggle authentication features on or off. When a feature is disabled,
    | its corresponding routes and UI elements will not be registered.
    |
    */

    'features' => [
        Features::login(),
        Features::registration(),
        Features::logout(),
        Features::updateProfileInformation(),
        Features::updatePasswords(),
        Features::emailVerification(),
        // Add Features::twoFactorAuthentication() to enable authenticator-based 2FA.
    ],

    'routes' => [
        'mode' => env(key: 'AUTHKIT_PRESET_ROUTES_MODE', default: 'package'),
    ],

    'guard' => env(key: 'AUTHKIT_PRESET_GUARD', default: 'web'),

    /*
    |--------------------------------------------------------------------------
    | Additional user populations
    |--------------------------------------------------------------------------
    |
    | The routes above are mounted once for the primary guard. An application with a second kind
    | of user -- staff on an `admin` guard alongside customers on `web` -- lists it here and gets
    | the same authentication routes again, under their own URL prefix and route-name prefix.
    |
    |     'guards' => [
    |         'admin' => ['prefix' => 'admin/auth', 'name' => 'admin.'],
    |     ],
    |
    | Both keys are optional and default to '<guard>/<web prefix>' and '<guard>.'. The guard
    | itself must exist in config/auth.php.
    |
    | An additional mount registers nobody, whatever the features above say, unless it sets
    | 'registration' => true. The primary mount is not affected.
    |
    */

    'guards' => [],

    /*
    |--------------------------------------------------------------------------
    | Host
    |--------------------------------------------------------------------------
    |
    | Null serves the primary mount on every host, under the web prefix: example.com/auth/login.
    | A host name serves it there only: set it to auth.example.com, with the web prefix empty if
    | you like, for auth.example.com/login. Each entry under `guards` takes its own `domain`.
    |
    */

    'domain' => env(key: 'AUTHKIT_PRESET_DOMAIN'),

    /*
    |--------------------------------------------------------------------------
    | Account area
    |--------------------------------------------------------------------------
    |
    | Off until a guard is listed, here or with AuthPreset::account(). Each entry takes `path`
    | ('account'), `domain` (null is the guard's sign-in host, and no other host is accepted) and
    | `names` (['name'], or ['first_name', 'last_name']).
    |
    |     'account' => ['web' => ['path' => 'account']],
    |
    | The pages need a verified email address, so the guard's model implements MustVerifyEmail
    | and the email verification feature is on.
    |
    */

    'account' => [],

    /*
    |--------------------------------------------------------------------------
    | Sessions
    |--------------------------------------------------------------------------
    |
    | `remember_minutes` is how long "remember me" lasts on every mount guard that sets no
    | `remember` of its own in config/auth.php; unset, Laravel's 400 days apply.
    | `host_cookie` gives the session cookie the `__Host-` name prefix when it is Secure, for `/`
    | and has no domain, which stops a sibling subdomain setting it. Changing the name signs
    | everyone out once. The installer turns both on.
    |
    */

    'session' => [
        'remember_minutes' => env(key: 'AUTHKIT_PRESET_REMEMBER_MINUTES'),
        'host_cookie'      => env(key: 'AUTHKIT_PRESET_HOST_COOKIE', default: false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Route name prefix
    |--------------------------------------------------------------------------
    |
    | Route names are a flat, global registry shared with the host application and every other
    | package: a second claimant on `login` silently replaces the first, and the damage surfaces
    | far away as the wrong controller answering. Names are therefore vendor-scoped by default.
    |
    | The framework resolves several of these names itself -- the guest redirect calls
    | route('login'), the verified middleware resolves verification.notice, and the password-reset
    | and email-verification notifications build their links from password.reset and
    | verification.verify. This package rewires all of them to match whatever prefix is set here,
    | so scoping the names does not break the flows that depend on them.
    |
    | One limit is worth knowing. The rewiring is a URL-generator hook, consulted when a name is
    | not found, so `route('login')` keeps working from anywhere -- including code that does not
    | exist yet. `Route::has('login')` does not go through it: it asks the route collection
    | directly and will answer false. Code guarding a link with Route::has() must ask for the
    | scoped name, and AuthPreset::routeName('login') builds it whatever this prefix is set to.
    |
    | Swapping the route collection would close that gap, and was rejected: `route:cache` replaces
    | it with a CompiledRouteCollection, so the fallback would work in development and vanish in
    | production.
    |
    | Set this to '' for bare names, if an application or a third-party package already depends on
    | them. Nothing else needs changing: the rewiring follows the prefix.
    |
    */

    'route_name_prefix' => env(key: 'AUTHKIT_PRESET_ROUTE_NAME_PREFIX', default: 'laranail-auth.'),

    /*
    |--------------------------------------------------------------------------
    | Route Prefixes
    |--------------------------------------------------------------------------
    */

    'prefix' => [
        'web' => env(key: 'AUTHKIT_PRESET_WEB_PREFIX', default: 'auth'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Route Middleware
    |--------------------------------------------------------------------------
    */

    'middleware' => [
        'web' => ['web'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sending forms without a page load
    |--------------------------------------------------------------------------
    |
    | Off by default. On, the pages send their forms with fetch, show errors beside the fields and
    | report in toasts; the same routes, validation, throttles and CSRF check answer, and every form
    | still works without JavaScript. Publish the assets with the
    | `laranail::authkit-preset-assets` tag. Set `alpine` to false when your own bundle already
    | loads Alpine on these pages.
    |
    */

    'ajax' => [
        'enabled' => (bool) env(key: 'AUTHKIT_PRESET_AJAX', default: false),
        'alpine'  => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sensitive route throttles
    |--------------------------------------------------------------------------
    |
    | Named limiters for authenticated credential checks: password confirmation, password update,
    | and two-factor management. Each endpoint has its own counter, and every request is counted
    | against both a per-account budget (`max_attempts`) and a per-client-IP budget
    | (`per_ip_max_attempts`), in the same `decay_minutes` window. A guest route such as the
    | sign-in challenge has no account, so only its per-IP budget applies.
    |
    */

    'throttles' => [
        'password_confirmation'     => ['max_attempts' => 5, 'per_ip_max_attempts' => 10, 'decay_minutes' => 1],
        'password_update'           => ['max_attempts' => 5, 'per_ip_max_attempts' => 10, 'decay_minutes' => 1],
        'two_factor_begin'          => ['max_attempts' => 10, 'per_ip_max_attempts' => 20, 'decay_minutes' => 1],
        'two_factor_confirm'        => ['max_attempts' => 5, 'per_ip_max_attempts' => 10, 'decay_minutes' => 1],
        'two_factor_disable'        => ['max_attempts' => 5, 'per_ip_max_attempts' => 10, 'decay_minutes' => 1],
        'two_factor_recovery_codes' => ['max_attempts' => 5, 'per_ip_max_attempts' => 10, 'decay_minutes' => 1],
        'two_factor_challenge'      => ['max_attempts' => 5, 'per_ip_max_attempts' => 5, 'decay_minutes' => 1],
        // The sign-in pages have no account to count, so the per-address figure decides.
        'login'          => ['max_attempts' => 10, 'per_ip_max_attempts' => 10, 'decay_minutes' => 1],
        'register'       => ['max_attempts' => 10, 'per_ip_max_attempts' => 10, 'decay_minutes' => 1],
        'password_email' => ['max_attempts' => 10, 'per_ip_max_attempts' => 10, 'decay_minutes' => 1],
        'password_reset' => ['max_attempts' => 10, 'per_ip_max_attempts' => 10, 'decay_minutes' => 1],
        'passkey'        => ['max_attempts' => 10, 'per_ip_max_attempts' => 10, 'decay_minutes' => 1],
        'verification'   => ['max_attempts' => 6, 'per_ip_max_attempts' => 12, 'decay_minutes' => 1],
        'email_change'   => ['max_attempts' => 6, 'per_ip_max_attempts' => 12, 'decay_minutes' => 1],
        'profile_update' => ['max_attempts' => 10, 'per_ip_max_attempts' => 20, 'decay_minutes' => 1],
    ],

    /*
    |--------------------------------------------------------------------------
    | Code Input
    |--------------------------------------------------------------------------
    |
    | How the six-digit code fields look (emailed code on the confirm-password and locked-session
    | pages, authenticator setup). 'grouped' shows 123 456, 'segmented' six boxes, 'single' one
    | spaced field and 'masked' dots. The sign-in challenge stays a plain field, because it also
    | takes a recovery code. 'engine' is 'vanilla' (otp's own script) or 'alpine' (otp's Alpine
    | plugin, which the application registers). Publish otp's script and stylesheet with
    | `php artisan vendor:publish --tag=laranail::otp-assets`; without them every variant still
    | submits as a plain field.
    |
    */
    'code_input' => [
        'variant' => env(key: 'AUTHKIT_PRESET_CODE_INPUT', default: 'grouped'),
        'engine'  => env(key: 'AUTHKIT_PRESET_CODE_ENGINE', default: 'vanilla'),
    ],

    'bot_protection' => [
        'provider' => env(key: 'CAPTCHA_PROVIDER', default: 'turnstile'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tailwind CDN fallback
    |--------------------------------------------------------------------------
    |
    | With no built assets, the layout can load Tailwind's browser build from cdn.jsdelivr.net. That
    | runs a third party's script on the pages where people type passwords, so null (the default)
    | allows it in the `local` and `testing` environments only. Set true to allow it everywhere, or
    | false to never load it. Elsewhere, build your assets.
    |
    */

    // A view namespace to take pages from, a page it lacks keeping this package's. A mount's
    // `design` wins over it, and a page named under `views` wins over both.
    'design' => null,

    // Pages rendered from the application's own view instead: ['login' => 'auth.sign-in'].
    'views' => [],

    'tailwind_cdn' => env(key: 'AUTHKIT_PRESET_TAILWIND_CDN'),

    /*
    |--------------------------------------------------------------------------
    | Branding
    |--------------------------------------------------------------------------
    |
    | What the auth pages show as the product: its name (null uses app.name), a logo and a favicon
    | (an https:// URL or a path on this site), and a primary colour with an optional hover shade
    | (#rgb or #rrggbb). A value that is not one of those is ignored, never printed, so a setting
    | cannot carry markup or script into the page.
    |
    */

    'branding' => [
        'name'          => env(key: 'AUTHKIT_PRESET_BRAND_NAME'),
        'logo_url'      => env(key: 'AUTHKIT_PRESET_BRAND_LOGO_URL'),
        'favicon_url'   => env(key: 'AUTHKIT_PRESET_BRAND_FAVICON_URL'),
        'primary_color' => env(key: 'AUTHKIT_PRESET_BRAND_PRIMARY_COLOR'),
        'hover_color'   => env(key: 'AUTHKIT_PRESET_BRAND_HOVER_COLOR'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Redirects
    |--------------------------------------------------------------------------
    |
    | Where to redirect users after a successful login.
    |
    */

    'redirects' => [
        'after_login'        => env(key: 'AUTHKIT_PRESET_AFTER_LOGIN', default: '/dashboard'),
        'after_registration' => env(key: 'AUTHKIT_PRESET_AFTER_REGISTRATION', default: '/dashboard'),
        'after_logout'       => env(key: 'AUTHKIT_PRESET_AFTER_LOGOUT', default: '/'),
    ],

];
