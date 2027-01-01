<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Support;

use LogicException;
use InvalidArgumentException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Simtabi\Laranail\AuthKit\Support\AuthKitBuilder;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Declares a second kind of user: its guard, provider, reset broker and mount.
 *
 * It writes ordinary `auth.*` and `laranail.authkit-preset.guards.*` config and nothing else, so a
 * mount declared here and one declared in the config file are the same thing. Call it from a
 * service provider's register(), before the routes load.
 *
 * ```php
 * AuthPreset::addGuard('admin')->model(Admin::class)->domain('admin.example.com')->dashboard('/admin')->register();
 * ```
 */
final class GuardBuilder
{
    /** @var class-string|null */
    private ?string $model = null;

    private ?string $provider = null;

    private ?string $resetTable = null;

    /** @var array<string, mixed> */
    private array $mount = [];

    private ?int $rememberMinutes = null;

    private bool $sharedSession = false;

    private ?bool $underGuard = null;

    public function __construct(
        private readonly string $name,
        private readonly Config $config,
    ) {}

    /** @param class-string $model an Eloquent model that can sign in; it names the user table */
    public function model(string $model): self
    {
        $this->model = $model;

        return $this;
    }

    public function provider(string $provider): self
    {
        $this->provider = $provider;

        return $this;
    }

    /** The password reset token table, `<guard>_password_reset_tokens` unless set. */
    public function resetTable(string $table): self
    {
        $this->resetTable = $table;

        return $this;
    }

    /**
     * Where the guard's pages sit. The guard's name goes in front when asked, and on its own when a
     * mount without a host of its own would otherwise land on the primary guard's pages:
     * `prefix('auth')` for `staff` is `staff/auth`.
     *
     * @param ?bool $underGuard true always nests under the guard's name, false never does
     */
    public function prefix(string $prefix, ?bool $underGuard = null): self
    {
        $this->mount['prefix'] = $prefix;
        $this->underGuard = $underGuard;

        return $this;
    }

    public function routeName(string $name): self
    {
        $this->mount['name'] = $name;

        return $this;
    }

    public function domain(string $domain): self
    {
        $this->mount['domain'] = $domain;

        return $this;
    }

    /**
     * Added to every route of this mount, the sign-in pages included. Middleware that needs a
     * signed-in user is refused: it would lock those pages.
     *
     * @param list<string> $middleware
     */
    public function middleware(array $middleware): self
    {
        foreach ($middleware as $entry) {
            if (in_array(explode(':', $entry)[0], ['auth', 'verified', 'password.confirm'], true)) {
                $this->refuse(sprintf(
                    'cannot use [%s] on the whole mount, because its sign-in pages would need a signed-in user; the account pages already require one, and requireVerifiedEmail() covers verification',
                    $entry,
                ));
            }
        }

        $this->mount['middleware'] = $middleware;

        return $this;
    }

    /** Where this guard lands after signing in or registering. */
    public function dashboard(string $url): self
    {
        $this->mount['redirects'] = ['after_login' => $url, 'after_registration' => $url];

        return $this;
    }

    /** This mount's dashboard and account pages need a verified email address. */
    public function requireVerifiedEmail(): self
    {
        $this->mount['verified_email'] = true;

        return $this;
    }

    /** A captcha on this mount's guest forms, whatever the bot-protection feature says for the others. */
    public function captcha(bool $enabled = true): self
    {
        $this->mount['captcha'] = $enabled;

        return $this;
    }

    /** This mount's own figures for one of the named limiters under `throttles`. */
    public function throttle(string $name, int $maxAttempts, int $perIpMaxAttempts, int $decayMinutes = 1): self
    {
        if (! is_array($this->config->get('laranail.authkit-preset.throttles.' . $name))) {
            $this->refuse(sprintf('has no throttle [%s]', $name));
        }

        $this->mount['throttles'][$name] = [
            'max_attempts'        => $maxAttempts,
            'per_ip_max_attempts' => $perIpMaxAttempts,
            'decay_minutes'       => $decayMinutes,
        ];

        return $this;
    }

    /** What is left null keeps the application's branding. */
    public function branding(
        ?string $name = null,
        ?string $logoUrl = null,
        ?string $faviconUrl = null,
        ?string $primaryColor = null,
        ?string $hoverColor = null,
    ): self {
        $this->mount['branding'] = array_filter([
            'name'          => $name,
            'logo_url'      => $logoUrl,
            'favicon_url'   => $faviconUrl,
            'primary_color' => $primaryColor,
            'hover_color'   => $hoverColor,
        ], static fn (?string $value): bool => $value !== null);

        return $this;
    }

    /** Take this mount's pages from a registered view namespace, page by page. */
    public function design(string $namespace): self
    {
        $this->mount['design'] = $namespace;

        return $this;
    }

    /** Render one of this mount's pages from the application's own view. */
    public function template(string $page, string $view): self
    {
        AuthPreset::assertPage($page);
        $this->mount['views'][$page] = $view;

        return $this;
    }

    public function registration(bool $open = true): self
    {
        $this->mount['registration'] = $open;

        return $this;
    }

    public function rememberFor(int $minutes): self
    {
        $this->rememberMinutes = $minutes;

        return $this;
    }

    /**
     * Keep this guard in the session the other guards use. By default a guard on the main host has
     * a session of its own, on its prefix and dashboard paths.
     */
    public function sharedSession(): self
    {
        $this->sharedSession = true;

        return $this;
    }

    /**
     * More paths of the application that belong to this guard, served from its session.
     *
     * @param list<string> $paths
     */
    public function sessionPaths(array $paths): self
    {
        $this->mount['session_paths'] = $paths;

        return $this;
    }

    /** Let this guard's users impersonate another guard's, through laranail/impersonator. */
    public function impersonates(string $guard): self
    {
        $this->mount['impersonates'] = $guard;

        return $this;
    }

    public function register(): void
    {
        $model = $this->model;
        $provider = $this->provider ?? str($this->name)->plural()->toString();
        $table = $this->resetTable ?? $this->name . '_password_reset_tokens';

        if ($this->name === AuthPreset::guard()) {
            $this->refuse('is the primary guard, which Fortify and the preset configure');
        }

        if ($model === null || ! is_subclass_of($model, Model::class) || ! is_subclass_of($model, Authenticatable::class)) {
            $this->refuse('needs model(): an Eloquent model that can sign in');
        }

        // Laravel's `verified` lets a model without the contract through, so ask for it here.
        if (($this->mount['verified_email'] ?? false) && ! is_subclass_of($model, MustVerifyEmail::class)) {
            $this->refuse(sprintf('requires a verified email, which [%s] cannot give; implement MustVerifyEmail', $model));
        }

        $this->nestPrefix();

        $guard = ['driver' => 'session', 'provider' => $provider];
        $existing = $this->config->get('auth.guards.' . $this->name);

        if (is_array($existing) && ($existing['driver'] ?? null) !== 'session') {
            $this->refuse('is already defined in auth.guards with another driver');
        }

        if (is_array($existing) && ($existing['provider'] ?? null) !== $provider) {
            $this->refuse('is already defined in auth.guards with another provider');
        }

        foreach ((array) $this->config->get('auth.providers', []) as $name => $other) {
            if (($other['model'] ?? null) === $model && $name !== $provider) {
                $this->refuse(sprintf('would sign in [%s], which the [%s] provider already does', $model, $name));
            }
        }

        foreach ((array) $this->config->get('auth.guards', []) as $name => $other) {
            if ($name !== $this->name && ($other['provider'] ?? null) === $provider) {
                $this->refuse(sprintf('would share the [%s] provider with the [%s] guard', $provider, $name));
            }
        }

        foreach ((array) $this->config->get('auth.passwords', []) as $name => $broker) {
            if (($broker['table'] ?? null) === $table && $name !== $provider) {
                $this->refuse(sprintf('would share the [%s] reset table with the [%s] broker', $table, $name));
            }
        }

        // The mounts are read as the package boots, so a guard added later would have no pages.
        // @facade-call-exempt: Static declaration API asks whether boot has passed, retaining nothing.
        if (app()->bound(AuthKitBuilder::BOOTED)) {
            throw new LogicException(sprintf('laranail/authkit-preset: register the [%s] guard from a service provider\'s register(), not boot().', $this->name));
        }

        $this->config->set('auth.guards.' . $this->name, $this->rememberMinutes === null
            ? $guard
            : [...$guard, 'remember' => $this->rememberMinutes]);
        $this->config->set('auth.providers.' . $provider, ['driver' => 'eloquent', 'model' => $model]);
        $this->config->set('auth.passwords.' . $provider, ['provider' => $provider, 'table' => $table, 'expire' => 60, 'throttle' => 60]);
        $this->config->set('laranail.authkit-preset.guards.' . $this->name, [...$this->withSessionPaths(), 'passwords' => $provider]);
    }

    /** Settled here, so the domain counts however late in the chain it was given. */
    private function nestPrefix(): void
    {
        $prefix = $this->mount['prefix'] ?? null;

        if (! is_string($prefix) || $this->underGuard === false) {
            return;
        }

        $prefix = trim($prefix, '/');
        $takesPrimary = ($this->mount['domain'] ?? null) === $this->config->get('laranail.authkit-preset.domain')
            && $prefix === trim(AuthPreset::webPrefix(), '/');

        if (($this->underGuard === true || $takesPrimary) && $prefix !== $this->name && ! str_starts_with($prefix, $this->name . '/')) {
            $this->mount['prefix'] = rtrim($this->name . '/' . $prefix, '/');
        }
    }

    /**
     * A host of its own already separates the session cookie, and impersonation signs in through
     * the session the two guards share.
     *
     * @return array<string, mixed>
     */
    private function withSessionPaths(): array
    {
        if ($this->sharedSession || isset($this->mount['domain']) || isset($this->mount['impersonates'])) {
            return $this->mount;
        }

        $prefix = (string) ($this->mount['prefix'] ?? $this->name . '/' . AuthPreset::webPrefix());
        $dashboard = (string) parse_url((string) ($this->mount['redirects']['after_login'] ?? ''), PHP_URL_PATH);
        $paths = [$prefix, $dashboard, ...($this->mount['session_paths'] ?? [])];

        return [...$this->mount, 'session_paths' => array_values(array_unique(array_filter(
            array_map(static fn (string $path): string => trim($path, '/'), $paths),
        )))];
    }

    private function refuse(string $why): never
    {
        throw new InvalidArgumentException(sprintf('laranail/authkit-preset: the [%s] guard %s.', $this->name, $why));
    }
}
