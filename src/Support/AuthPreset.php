<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Support;

use LogicException;
use InvalidArgumentException;
use Simtabi\Laranail\AuthKit\Preset\Features;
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

        return self::guard();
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
     * @return array<int, array{guard: string, prefix: string, name: string}>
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
