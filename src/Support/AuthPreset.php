<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Support;

use LogicException;
use Illuminate\Routing\Route;
use InvalidArgumentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\StatefulGuard;
use Simtabi\Laranail\AuthKit\Preset\Features;
use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\AuthKit\Preset\Enums\FrontendStack;

class AuthPreset
{
    // apiPrefix()/apiMiddleware() are deliberately absent. The REST API ships from
    // laranail/authkit, which reads laranail.authkit.api.*; accessors here would have been keys an
    // application could set with no effect.

    public static function stack(): FrontendStack
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return FrontendStack::from(value: config(key: 'laranail.authkit-preset.stack', default: 'blade'));
    }

    public static function guard(): string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return config(key: 'laranail.authkit-preset.guard', default: 'web');
    }

    public static function guardForCurrentRoute(): string
    {
        return self::mountGuardForCurrentRoute() ?? self::guard();
    }

    /** The guard of the mount serving this request, or null when the route belongs to no mount. */
    public static function mountGuardForCurrentRoute(): ?string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $name = request()->route()?->getName() ?? '';

        // The primary prefix also matches additional mounts; prefer the most specific name.
        $mounts = self::mounts();
        usort($mounts, static fn (array $left, array $right): int => strlen($right['name']) <=> strlen($left['name']));

        foreach ($mounts as $mount) {
            if (str_starts_with($name, $mount['name'])) {
                return $mount['guard'];
            }
        }

        return null;
    }

    /**
     * Whether a mount may create accounts. The primary mount always may, subject to the
     * registration feature and AuthKit's policy; an additional one only when its `registration`
     * option is `true`.
     */
    public static function mountAllowsRegistration(string $guard): bool
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return $guard === self::guard() || config(key: "laranail.authkit-preset.guards.{$guard}.registration") === true;
    }

    /**
     * `mountAllowsRegistration()` for the mount serving this request. True outside the mounts.
     *
     * The route has to carry the mount's name prefix and its URL prefix, so an application's own
     * `admin.` routes are not taken for the mount when the route name prefix is empty.
     */
    public static function currentRouteAllowsRegistration(): bool
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $route = request()->route();

        if (! $route instanceof Route) {
            return true;
        }

        $name = (string) $route->getName();
        $uri = '/' . $route->uri() . '/';

        // The primary prefix also matches additional mounts; prefer the most specific name.
        $mounts = self::mounts();
        usort($mounts, static fn (array $left, array $right): int => strlen($right['name']) <=> strlen($left['name']));

        foreach ($mounts as $mount) {
            $prefix = trim($mount['prefix'], '/');

            if (str_starts_with($name, $mount['name']) && ($prefix === '' || str_contains($uri, "/{$prefix}/"))) {
                return self::mountAllowsRegistration($mount['guard']);
            }
        }

        return true;
    }

    /**
     * Sign the mount's guard out after AuthKit ended the session's lifetime.
     *
     * AuthKit signs out `laranail.authkit.guard` only. Flushing the session is not enough for any
     * other guard: its remember-me cookie would sign the browser straight back in. Nothing happens
     * when AuthKit has already signed this guard out.
     */
    public static function signOutExpired(string $guard): void
    {
        // @facade-call-exempt: Public static API acts on the current request's guard without retaining request state.
        $instance = auth()->guard($guard);

        if ($instance instanceof StatefulGuard && $instance->check()) {
            $instance->logout();
        }
    }

    /**
     * The `password.confirm` middleware for a mount.
     *
     * Laravel's middleware redirects to the bare `password.confirm` route, which is the primary
     * mount's page and signs in against the primary guard. An additional mount has to name its own.
     */
    public static function confirmMiddleware(string $guard): string
    {
        foreach (self::mounts() as $mount) {
            if ($mount['guard'] === $guard && ! $mount['primary']) {
                return 'password.confirm:' . $mount['name'] . 'password.confirm';
            }
        }

        return 'password.confirm';
    }

    /**
     * The Eloquent model class behind a guard's configured provider, or null when it has none.
     *
     * Additional mounts can serve a distinct user population -- staff on an `admin` guard with an
     * `Admin` model beside customers on `web` -- so anything that creates or looks up a user on a
     * mount has to follow the guard's provider rather than the package's primary user model.
     */
    public static function modelForGuard(string $guard): ?string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $provider = config(key: "auth.guards.{$guard}.provider");
        if (! is_string($provider) || $provider === '') {
            // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
            $provider = config(key: 'auth.defaults.provider');
        }

        if (! is_string($provider) || $provider === '') {
            return null;
        }

        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $model = config(key: "auth.providers.{$provider}.model");

        return is_string($model) && $model !== '' ? $model : null;
    }

    /**
     * Whether a passkey's owner belongs to the population served by the given guard.
     *
     * Passkey rows store only an id, and two guards can have populations with overlapping ids. The
     * guard signs in by id, so its own provider must load the very same row (connection, table and
     * key) for that id. A class check is not enough: an `Admin` model that extends `User` is an
     * `instanceof User`, and signing its id into the `web` guard would open another account.
     */
    public static function passkeyBelongsToGuard(\Laravel\Passkeys\Passkey $passkey, string $guard): bool
    {
        $owner = $passkey->getRelationValue('user');

        if (! $owner instanceof Model || ! $owner instanceof Authenticatable) {
            return false;
        }

        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $name = config(key: "auth.guards.{$guard}.provider");

        if (! is_string($name) || $name === '') {
            return false;
        }

        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $account = auth()->createUserProvider($name)?->retrieveById($owner->getAuthIdentifier());

        return $account instanceof Model && $account->is($owner);
    }

    /**
     * Whether a passkey belongs to the exact account authenticated on the current mount.
     *
     * Model::is() compares the table/connection as well as the key, so an admin and a customer
     * holding the same id on separate providers are not treated as the same owner.
     */
    public static function passkeyOwnedByUser(\Laravel\Passkeys\Passkey $passkey, Authenticatable $user): bool
    {
        $owner = $passkey->getRelationValue('user');

        return $owner instanceof Model && $user instanceof Model && $owner->is($user);
    }

    public static function webPrefix(): string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return config(key: 'laranail.authkit-preset.prefix.web', default: 'auth');
    }

    /** @return array<int, string> */
    public static function webMiddleware(): array
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return config(key: 'laranail.authkit-preset.middleware.web', default: ['web']);
    }

    /**
     * The CSRF middleware class this Laravel version actually registers in the `web` group.
     *
     * Laravel 13 renamed it to PreventRequestForgery and kept ValidateCsrfToken and
     * VerifyCsrfToken as deprecated subclasses; Laravel 12 registers ValidateCsrfToken. Excluding
     * a class the group does not hold is a silent no-op -- the route stays CSRF-protected and
     * Apple's POST callback answers 419 with nothing in the log to explain it -- so this resolves
     * whichever one is really there rather than naming one and hoping.
     *
     * Order matters: on Laravel 13 all three classes exist, and only the first is registered.
     */
    public static function csrfMiddleware(): string
    {
        foreach ([
            'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery',
            'Illuminate\\Foundation\\Http\\Middleware\\ValidateCsrfToken',
            'Illuminate\\Foundation\\Http\\Middleware\\VerifyCsrfToken',
        ] as $class) {
            if (class_exists($class)) {
                return $class;
            }
        }

        // Unreachable on any supported version; returning the current name keeps the type honest.
        return 'Illuminate\\Foundation\\Http\\Middleware\\PreventRequestForgery';
    }

    /**
     * The prefix every route name carries.
     *
     * See the config block for why this is not empty by default, and what this package rewires so
     * that scoping the names does not break the framework flows that resolve them.
     */
    public static function routeNamePrefix(): string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return (string) config(key: 'laranail.authkit-preset.route_name_prefix', default: 'laranail-auth.');
    }

    /** A fully-qualified route name, for anything that has to resolve one by name. */
    public static function routeName(string $name): string
    {
        return self::routeNamePrefix() . $name;
    }

    /** A route on the active guard's mount, without retaining request state. */
    public static function routeNameForCurrentRoute(string $name): string
    {
        $guard = self::guardForCurrentRoute();
        foreach (self::mounts() as $mount) {
            if ($mount['guard'] === $guard) {
                return $mount['name'] . $name;
            }
        }

        return self::routeName($name);
    }

    /**
     * Every user population these routes are mounted for.
     *
     * The first entry is the primary one and keeps the bare route names -- `login`, `dashboard`,
     * `password.request` -- because Laravel and Fortify resolve those by exact name: the
     * framework's own guest redirect calls route('login'), and the verified middleware resolves
     * verification.notice. Renaming them breaks the framework, which is why they are not
     * vendor-scoped.
     *
     * Additional populations are configured under `guards` and each gets its own URL prefix and
     * route-name prefix, so `admin.login` sits beside `login` without either shadowing the other.
     *
     * @return array<int, array{guard: string, prefix: string, name: string, primary: bool}>
     */
    public static function mounts(): array
    {
        $mounts = [[
            'guard'   => self::guard(),
            'prefix'  => self::webPrefix(),
            'name'    => self::routeNamePrefix(),
            'primary' => true,
        ]];

        /** @var array<string, array{prefix?: string, name?: string}> $additional */
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $additional = config(key: 'laranail.authkit-preset.guards', default: []);

        foreach ($additional as $guard => $options) {
            if (! is_string($guard) || $guard === self::guard()) {
                continue;
            }

            $mounts[] = [
                'guard'   => $guard,
                'prefix'  => (string) ($options['prefix'] ?? $guard . '/' . self::webPrefix()),
                'name'    => self::routeNamePrefix() . (string) ($options['name'] ?? $guard . '.'),
                'primary' => false,
            ];
        }

        return $mounts;
    }

    public static function afterLoginRedirect(): string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return config(key: 'laranail.authkit-preset.redirects.after_login', default: '/dashboard');
    }

    public static function afterRegistrationRedirect(): string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return config(key: 'laranail.authkit-preset.redirects.after_registration', default: '/dashboard');
    }

    public static function afterLogoutRedirect(): string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return config(key: 'laranail.authkit-preset.redirects.after_logout', default: '/');
    }

    /**
     * Where a browser whose session AuthKit has ended goes to sign in again: this mount's login page,
     * or the after-logout page when the login feature is off and there is no login page to send it to.
     */
    public static function signInUrl(): string
    {
        return Features::enabled(Features::login())
            ? route(self::routeNameForCurrentRoute('login'))
            : self::afterLogoutRedirect();
    }

    /**
     * The branding the layout shows, with every value that is not safe to print dropped.
     *
     * A URL must be https:// or a path on this site, so `javascript:` and `data:` never reach an
     * attribute; a colour must be a hex value, so nothing can close the `<style>` block it goes in.
     *
     * @return array{name: string, logo_url: ?string, favicon_url: ?string, primary_color: ?string, hover_color: ?string}
     */
    public static function branding(): array
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $brand = (array) config(key: 'laranail.authkit-preset.branding', default: []);
        $name = $brand['name'] ?? null;
        $url = static fn (mixed $value): ?string => is_string($value) && preg_match('~^(?:https://[^\s"\'<>]+|/(?!/)[^\s"\'<>]*)$~', $value) === 1 ? $value : null;
        $colour = static fn (mixed $value): ?string => is_string($value) && preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value) === 1 ? $value : null;
        $primary = $colour($brand['primary_color'] ?? null);

        return [
            // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
            'name'          => is_string($name) && trim($name) !== '' ? $name : (string) config(key: 'app.name', default: 'Laravel'),
            'logo_url'      => $url($brand['logo_url'] ?? null),
            'favicon_url'   => $url($brand['favicon_url'] ?? null),
            'primary_color' => $primary,
            'hover_color'   => $primary === null ? null : ($colour($brand['hover_color'] ?? null) ?? $primary),
        ];
    }

    /**
     * How a six-digit code field looks: one of laranail/otp's input variants.
     *
     * Grouped (123 456) is the default. An unknown name throws, because laranail/otp's input would
     * throw on it at render time, on a page a person is waiting at.
     *
     * @return 'grouped'|'segmented'|'single'|'masked'
     */
    public static function codeInputVariant(): string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $variant = config(key: 'laranail.authkit-preset.code_input.variant', default: 'grouped');

        if (! in_array($variant, ['grouped', 'segmented', 'single', 'masked'], true)) {
            throw new InvalidArgumentException(sprintf('Unknown code input variant [%s]. Use grouped, segmented, single or masked.', is_scalar($variant) ? (string) $variant : get_debug_type($variant)));
        }

        return $variant;
    }

    /**
     * The group size laranail/otp's input needs for the grouped variant, and nothing for the others.
     */
    public static function codeInputGroups(): ?int
    {
        return self::codeInputVariant() === 'grouped' ? 3 : null;
    }

    /**
     * Which script drives the code field: otp's own (`vanilla`) or its Alpine plugin (`alpine`).
     */
    public static function codeInputEngine(): string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $engine = config(key: 'laranail.authkit-preset.code_input.engine', default: 'vanilla');

        if (! in_array($engine, ['vanilla', 'alpine'], true)) {
            throw new InvalidArgumentException(sprintf('Unknown code input engine [%s]. Use vanilla or alpine.', is_scalar($engine) ? (string) $engine : get_debug_type($engine)));
        }

        return $engine;
    }

    /**
     * The view name for one of this package's pages, on the configured stack.
     *
     * @return view-string
     */
    public static function view(string $page): string
    {
        return match (self::stack()) {
            FrontendStack::Blade => 'laranail/authkit-preset::blade.' . $page,
            default              => throw new LogicException('The configured laranail/authkit-preset stack is not installed.'),
        };
    }
}
