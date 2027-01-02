<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Support;

use LogicException;
use Illuminate\Routing\Route;
use InvalidArgumentException;
use Laravel\Passkeys\Passkey;
use Illuminate\View\FileViewFinder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\StatefulGuard;
use Simtabi\Laranail\AuthKit\Preset\Features;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Simtabi\Laranail\AuthKit\Preset\Enums\FrontendStack;
use Simtabi\Laranail\AuthKit\Contracts\SecurityQuestionsInterface;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\AnswerAjaxWithJson;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\Mount\Authenticate;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\Mount\RedirectIfAuthenticated;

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
    public static function passkeyBelongsToGuard(Passkey $passkey, string $guard): bool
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
    public static function passkeyOwnedByUser(Passkey $passkey, Authenticatable $user): bool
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
        $middleware = config(key: 'laranail.authkit-preset.middleware.web', default: ['web']);

        // Last, so the session it reads the form's errors from has started.
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return config(key: 'laranail.authkit-preset.ajax.enabled', default: false)
            ? [...$middleware, AnswerAjaxWithJson::class]
            : $middleware;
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
        return self::routeNameForGuard(self::guardForCurrentRoute(), $name);
    }

    /** A route on the guard's mount; the primary mount's when the guard has none. */
    public static function routeNameForGuard(string $guard, string $name): string
    {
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
     * @return array<int, array{guard: string, prefix: string, name: string, primary: bool, domain?: string}>
     */
    public static function mounts(): array
    {
        $mounts = [[
            'guard'   => self::guard(),
            'prefix'  => self::webPrefix(),
            'name'    => self::routeNamePrefix(),
            'primary' => true,
            // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
            ...self::domainEntry(config(key: 'laranail.authkit-preset.domain')),
        ]];

        /** @var array<string, array{prefix?: string, name?: string, domain?: string|null}> $additional */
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
                ...self::domainEntry($options['domain'] ?? null),
            ];
        }

        return $mounts;
    }

    /** Declare a second kind of user; see GuardBuilder. */
    public static function addGuard(string $name): GuardBuilder
    {
        // @facade-call-exempt: Public static declaration API reads config at call time, never retaining request data.
        return new GuardBuilder($name, app('config'));
    }

    /** Turn on the account area for a guard, the primary one unless named; see AccountBuilder. */
    public static function account(?string $guard = null): AccountBuilder
    {
        // @facade-call-exempt: Public static declaration API reads config at call time, never retaining request data.
        return new AccountBuilder($guard ?? self::guard(), app('config'));
    }

    /**
     * A guard's account area as it will be served, or null when it has none. An additional guard
     * on the main host gets its name in front of the default path, as its sign-in prefix does.
     *
     * @return array{path: string, domain?: string, names: list<string>}|null
     */
    public static function accountArea(string $guard): ?array
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $options = config(key: 'laranail.authkit-preset.account.' . $guard);

        if (! is_array($options)) {
            return null;
        }

        $mounts = array_column(self::mounts(), null, 'guard');
        $mount = $mounts[$guard] ?? null;
        $path = trim((string) ($options['path'] ?? 'account'), '/');

        if ($mount !== null && ! $mount['primary'] && ! isset($mount['domain'])) {
            // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
            $primary = config(key: 'laranail.authkit-preset.account.' . self::guard() . '.path');

            if ($path === 'account' || (is_string($primary) && $path === trim($primary, '/'))) {
                $path = $guard . '/' . $path;
            }
        }

        return [
            'path' => $path,
            ...self::domainEntry($options['domain'] ?? null),
            'names' => array_values((array) ($options['names'] ?? ['name'])),
        ];
    }

    /**
     * Refuse an account area that would not work: for a guard with no sign-in pages, on another
     * host than them, or on top of another area. And one whose pages nobody could open, because
     * they need a verified email address.
     */
    public static function assertAccountAreas(): void
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $configured = array_keys((array) config(key: 'laranail.authkit-preset.account', default: []));
        $mounts = array_column(self::mounts(), null, 'guard');
        $seen = [];

        foreach ($configured as $guard) {
            $guard = (string) $guard;
            $mount = $mounts[$guard] ?? null;
            $area = self::accountArea($guard);

            if ($area === null) {
                continue;
            }

            if ($mount === null) {
                throw new InvalidArgumentException(sprintf('laranail/authkit-preset: the [%s] guard has an account area but no sign-in pages; declare it with AuthPreset::addGuard().', $guard));
            }

            $host = $mount['domain'] ?? null;

            if (isset($area['domain']) && $area['domain'] !== $host) {
                throw new InvalidArgumentException(sprintf(
                    'laranail/authkit-preset: the [%s] guard signs in on %s but its account area is set to [%s]. Both must be on one host, so the session cookie stays host-only. Set the sign-in domain (%s) to [%s], or drop domain() from the account area.',
                    $guard,
                    $host === null ? 'every host' : '[' . $host . ']',
                    $area['domain'],
                    $mount['primary'] ? 'laranail.authkit-preset.domain' : 'addGuard()->domain()',
                    $area['domain'],
                ));
            }

            if ($area['path'] === '' && $host === null) {
                throw new InvalidArgumentException(sprintf('laranail/authkit-preset: the [%s] account area has an empty path, which takes the site root; only a guard with a domain of its own may do that.', $guard));
            }

            $key = ($host ?? '') . '/' . $area['path'];

            if (isset($seen[$key])) {
                throw new InvalidArgumentException(sprintf('laranail/authkit-preset: the [%s] and [%s] account areas are on the same host and path.', $seen[$key], $guard));
            }

            $seen[$key] = $guard;

            if (! Features::enabled(Features::emailVerification())) {
                throw new LogicException(sprintf('laranail/authkit-preset: the [%s] account area needs a verified email address, but email verification is off.', $guard));
            }

            $model = self::modelForGuard($guard);

            // Laravel's `verified` lets a model without the contract through, so ask for it here.
            if ($model === null || ! is_subclass_of($model, MustVerifyEmail::class)) {
                throw new LogicException(sprintf('laranail/authkit-preset: the [%s] account area needs a verified email address, which [%s] cannot give; implement MustVerifyEmail.', $guard, $model ?? 'its provider'));
            }
        }
    }

    /**
     * The full name of an account-area route on the current mount, or of the older page where the
     * mount has no such route, so a flow started in the account area returns to it.
     */
    public static function accountRouteOr(string $account, string $fallback): string
    {
        $name = self::routeNameForCurrentRoute($account);

        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return app('router')->has($name) ? $name : self::routeNameForCurrentRoute($fallback);
    }

    /** Usernames are on when AuthKit signs people in with one. */
    public static function usernamesEnabled(): bool
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return in_array('username', (array) config(key: 'laranail.authkit.login.identifiers', default: []), true);
    }

    /** Security questions are on, in an AuthKit release that has them. */
    public static function securityQuestionsEnabled(): bool
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return interface_exists(SecurityQuestionsInterface::class) && (bool) config(key: 'laranail.authkit.security_questions.enabled', default: false);
    }

    /** What to call a signed-in account, whichever name columns its area uses. */
    public static function displayName(object $user): string
    {
        $area = self::accountArea(self::guardForCurrentRoute());
        $columns = $area['names'] ?? ['name'];

        return trim(implode(' ', array_map(static fn (string $column): string => (string) data_get($user, $column), $columns)));
    }

    /**
     * Middleware a mount adds to its own routes.
     *
     * @return list<string>
     */
    public static function mountMiddleware(string $guard): array
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return array_values((array) config(key: "laranail.authkit-preset.guards.{$guard}.middleware", default: []));
    }

    /** The guard whose own session serves this path, the longest match winning; null for the shared one. */
    public static function sessionGuardForPath(string $path): ?string
    {
        $found = null;
        $length = 0;

        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        foreach ((array) config(key: 'laranail.authkit-preset.guards', default: []) as $guard => $options) {
            $prefixes = (array) ($options['session_paths'] ?? []);

            // A guard with a session of its own needs its account pages in it too.
            if ($prefixes !== [] && ($area = self::accountArea((string) $guard)) !== null) {
                $prefixes[] = $area['path'];
            }

            foreach ($prefixes as $prefix) {
                $prefix = trim((string) $prefix, '/');

                if ($prefix !== '' && strlen($prefix) > $length && ($path === $prefix || str_starts_with($path, $prefix . '/'))) {
                    [$found, $length] = [(string) $guard, strlen($prefix)];
                }
            }
        }

        return $found;
    }

    /** @return list<string> */
    public static function mountDomains(): array
    {
        return array_values(array_unique(array_column(self::mounts(), 'domain')));
    }

    /**
     * Two mounts on one host and prefix register the same URLs, and the later one silently loses
     * or takes them: one population's sign-in page would answer for another's.
     */
    public static function assertDistinctMounts(): void
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $mainHost = strtolower((string) parse_url((string) config(key: 'app.url'), PHP_URL_HOST));

        if (! isset(self::mounts()[0]['domain']) && in_array($mainHost, self::mountDomains(), true)) {
            throw new InvalidArgumentException(sprintf(
                'laranail/authkit-preset: a guard mount claims [%s], the host of app.url, which would take the primary mount offline there. Set laranail.authkit-preset.domain too.',
                $mainHost,
            ));
        }

        $seen = [];

        foreach (self::mounts() as $mount) {
            $key = ($mount['domain'] ?? '') . '/' . trim($mount['prefix'], '/');

            if (isset($seen[$key])) {
                throw new InvalidArgumentException(sprintf(
                    'laranail/authkit-preset: the [%s] and [%s] guards are mounted on the same host and prefix.',
                    $seen[$key],
                    $mount['guard'],
                ));
            }

            $seen[$key] = $mount['guard'];
        }
    }

    /**
     * Put `verified` on a mount's signed-in pages when the mount asks for it. Sign-in,
     * verification, sign-out, the lock and password confirmation stay reachable.
     *
     * @param array{guard: string, prefix: string, name: string, primary: bool, domain?: string} $mount
     */
    public static function requireVerifiedEmailOn(array $mount): void
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        if (config(key: "laranail.authkit-preset.guards.{$mount['guard']}.verified_email") !== true) {
            return;
        }

        if (! Features::enabled(Features::emailVerification())) {
            throw new LogicException(sprintf(
                'laranail/authkit-preset: the [%s] guard requires a verified email, but email verification is off.',
                $mount['guard'],
            ));
        }

        $pages = '/^' . preg_quote($mount['name'], '/')
            . '(dashboard|user-password\.|user-profile-information\.|user-email-change\.|user-two-factor\.|user-passkeys\.|user-sessions\.|passkey\.registration-options$|passkey\.store$|passkey\.destroy$)/';

        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            if (preg_match($pages, (string) $route->getName()) === 1) {
                $route->middleware('verified:' . $mount['name'] . 'verification.notice');
            }
        }
    }

    public static function authMiddleware(string $guard): string
    {
        return ($guard === self::guard() ? 'auth' : Authenticate::class) . ':' . $guard;
    }

    public static function guestMiddleware(string $guard): string
    {
        return ($guard === self::guard() ? 'guest' : RedirectIfAuthenticated::class) . ':' . $guard;
    }

    /**
     * The password broker a mount resets with, or null when its population has none -- in which
     * case the mount offers no reset rather than resetting someone else's.
     *
     * The primary mount, and an additional one sharing its provider, use `fortify.passwords`.
     * Another population names one with the mount's `passwords` option, or gets the first broker
     * in `auth.passwords` for its guard's provider.
     */
    public static function passwordBroker(string $guard): ?string
    {
        $broker = self::namedBroker($guard);

        if ($broker === null || $guard === self::guard()) {
            return $broker;
        }

        return self::sharesTokenTable($broker) ? null : $broker;
    }

    /**
     * The mount a mail to this account should link to: one whose guard loads its class, preferring
     * the one being served. Null when no mount does, and the framework's own link then stands.
     *
     * Chosen from the recipient, so a queued mail, a command or a call from another mount cannot
     * send one population a link into another's.
     *
     * @return array{guard: string, prefix: string, name: string, primary: bool, domain?: string}|null
     */
    public static function mountForAccount(object $account): ?array
    {
        $mounts = array_values(array_filter(
            self::mounts(),
            static fn (array $mount): bool => self::modelForGuard($mount['guard']) === $account::class,
        ));
        $current = self::mountGuardForCurrentRoute();

        foreach ($mounts as $mount) {
            if ($mount['guard'] === $current) {
                return $mount;
            }
        }

        return $mounts[0] ?? null;
    }

    /**
     * Whether a mount has a password reset to offer. The primary one always does, through
     * `fortify.passwords` or the application's default broker when that is unset.
     */
    public static function offersPasswordReset(string $guard): bool
    {
        return $guard === self::guard() || self::passwordBroker($guard) !== null;
    }

    public static function afterLoginRedirect(): string
    {
        return self::redirectFor('after_login', 'dashboard')
            // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
            ?? config(key: 'laranail.authkit-preset.redirects.after_login', default: '/dashboard');
    }

    public static function afterRegistrationRedirect(): string
    {
        return self::redirectFor('after_registration', 'dashboard')
            // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
            ?? config(key: 'laranail.authkit-preset.redirects.after_registration', default: '/dashboard');
    }

    public static function afterLogoutRedirect(): string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return config(key: 'laranail.authkit-preset.redirects.after_logout', default: '/');
    }

    /**
     * The redirect for a request on an additional mount, or null to use the package-wide one.
     *
     * The package-wide defaults are the primary mount's pages, which another guard cannot open. A
     * mount's `redirects` option wins; without one, the mount uses its own page.
     */
    public static function redirectFor(string $key, string $page): ?string
    {
        $guard = self::mountGuardForCurrentRoute();

        if ($guard === null || $guard === self::guard()) {
            return null;
        }

        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $configured = config(key: "laranail.authkit-preset.guards.{$guard}.redirects.{$key}");

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        // Every additional mount lands on its own page, whether it has a host or only a prefix.
        foreach (self::mounts() as $mount) {
            // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
            if ($mount['guard'] === $guard && app('router')->has($mount['name'] . $page)) {
                return route($mount['name'] . $page);
            }
        }

        return null;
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
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $brand = array_merge($brand, (array) config(key: 'laranail.authkit-preset.guards.' . self::guardForCurrentRoute() . '.branding', default: []));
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

    /** Whether the current mount's guest forms carry a captcha. */
    public static function captchaEnabled(): bool
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $own = config(key: 'laranail.authkit-preset.guards.' . self::guardForCurrentRoute() . '.captcha');

        return is_bool($own) ? $own : Features::enabled(Features::botProtection());
    }

    /** Only a page the package renders can be given a view of its own. */
    public static function assertPage(string $page): void
    {
        if (preg_match('/^[a-z0-9-]+$/', $page) !== 1 || ! is_file(__DIR__ . "/../../resources/views/blade/{$page}.blade.php")) {
            throw new InvalidArgumentException("laranail/authkit-preset has no page [{$page}].");
        }
    }

    /**
     * The view name for one of this package's pages, on the configured stack.
     *
     * @return view-string
     */
    public static function view(string $page): string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $own = config(key: 'laranail.authkit-preset.guards.' . self::guardForCurrentRoute() . '.views.' . $page)
            // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
            ?? config(key: 'laranail.authkit-preset.views.' . $page);

        $view = is_string($own) && $own !== '' ? $own : self::designed($page) ?? match (self::stack()) {
            FrontendStack::Blade => 'laranail/authkit-preset::blade.' . $page,
            default              => throw new LogicException('The configured laranail/authkit-preset stack is not installed.'),
        };

        return $view;
    }

    /** The view namespace the current mount's pages come from, or null for the package's own. */
    public static function activeDesign(): ?string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $design = config(key: 'laranail.authkit-preset.guards.' . self::guardForCurrentRoute() . '.design')
            // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
            ?? config(key: 'laranail.authkit-preset.design');

        return is_string($design) && $design !== '' ? $design : null;
    }

    /** The design's view for a page. A design need not draw every page. */
    private static function designed(string $page): ?string
    {
        $design = self::activeDesign();

        if ($design === null) {
            return null;
        }

        // A misspelt name would otherwise show the default pages without a word.
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $finder = view()->getFinder();

        if ($finder instanceof FileViewFinder && ! array_key_exists($design, $finder->getHints())) {
            throw new LogicException("No view namespace [{$design}] is registered for the laranail/authkit-preset design.");
        }

        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        return view()->exists("{$design}::{$page}") ? "{$design}::{$page}" : null;
    }

    private static function namedBroker(string $guard): ?string
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $primary = config(key: 'fortify.passwords');
        $primary = is_string($primary) ? $primary : null;

        if ($guard === self::guard()) {
            return $primary;
        }

        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $named = config(key: "laranail.authkit-preset.guards.{$guard}.passwords");

        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $provider = config(key: "auth.guards.{$guard}.provider");
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $brokers = (array) config(key: 'auth.passwords', default: []);

        if (is_string($named) && $named !== '') {
            if (($brokers[$named]['provider'] ?? null) !== $provider) {
                throw new InvalidArgumentException(sprintf(
                    'laranail/authkit-preset: the [%s] mount names the password broker [%s], which is not for its guard\'s users.',
                    $guard,
                    $named,
                ));
            }

            return $named;
        }

        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        if ($provider === config(key: 'auth.guards.' . self::guard() . '.provider')) {
            return $primary;
        }

        foreach ($brokers as $broker => $options) {
            if (($options['provider'] ?? null) === $provider) {
                return (string) $broker;
            }
        }

        return null;
    }

    /**
     * Whether another population's broker writes to the same token table. Tokens are keyed by the
     * email address alone, so one would stand for both accounts that have it.
     */
    private static function sharesTokenTable(string $broker): bool
    {
        // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
        $brokers = (array) config(key: 'auth.passwords', default: []);
        $store = static fn (array $options): string => ($options['connection'] ?? '') . '|' . ($options['table'] ?? '');
        $population = static function (array $options): string {
            $provider = (string) ($options['provider'] ?? '');

            // @facade-call-exempt: Public static route/view API reads the current mount and configuration without caching request data.
            return (string) (config(key: "auth.providers.{$provider}.model") ?? $provider);
        };

        $own = (array) ($brokers[$broker] ?? []);

        foreach ($brokers as $options) {
            if (is_array($options) && $store($options) === $store($own) && $population($options) !== $population($own)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The `domain` key of a mount, absent when it has none. A bare host name only: a route
     * parameter would have to be supplied to every `route()` call the package makes.
     *
     * @return array{domain?: string}
     */
    private static function domainEntry(mixed $domain): array
    {
        if ($domain === null || $domain === '') {
            return [];
        }

        if (! is_string($domain) || filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            throw new InvalidArgumentException(sprintf(
                'laranail/authkit-preset: a mount domain must be a bare host name such as auth.example.com, got [%s].',
                is_scalar($domain) ? (string) $domain : get_debug_type($domain),
            ));
        }

        return ['domain' => strtolower($domain)];
    }
}
