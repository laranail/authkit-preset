<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Support;

use InvalidArgumentException;
use Illuminate\Contracts\Config\Repository;
use Simtabi\Laranail\AuthKit\Preset\Enums\FrontendStack;

/**
 * The preset's step in AuthKit's chain: `AuthKit::configure()->preset(fn (PresetSetup $preset) => ...)`.
 * Each method writes `laranail.authkit-preset`; whatever is not named keeps its configured value.
 */
final class PresetSetup
{
    private const string KEY = 'laranail.authkit-preset';

    public function __construct(private readonly Repository $config) {}

    public function stack(FrontendStack $stack): self
    {
        return $this->set('stack', $stack->value);
    }

    /** The whole list, as `Features::*()` returns its entries: one not named is off. */
    public function features(string ...$features): self
    {
        return $this->set('features', array_values($features));
    }

    public function guard(string $guard): self
    {
        return $this->set('guard', $guard);
    }

    public function prefix(string $prefix): self
    {
        return $this->set('prefix.web', $prefix);
    }

    public function routeNames(string $prefix): self
    {
        return $this->set('route_name_prefix', $prefix);
    }

    public function domain(string $domain): self
    {
        return $this->set('domain', $domain);
    }

    /** The whole web stack, so include `web`. */
    public function middleware(string ...$middleware): self
    {
        return $this->set('middleware.web', array_values($middleware));
    }

    /** Serve the route files published into the application instead of the package's. */
    public function usingPublishedRoutes(): self
    {
        return $this->set('routes.mode', 'published');
    }

    public function branding(
        ?string $name = null,
        ?string $logoUrl = null,
        ?string $faviconUrl = null,
        ?string $primaryColor = null,
        ?string $hoverColor = null,
    ): self {
        return $this->setGiven('branding', [
            'name'          => $name,
            'logo_url'      => $logoUrl,
            'favicon_url'   => $faviconUrl,
            'primary_color' => $primaryColor,
            'hover_color'   => $hoverColor,
        ]);
    }

    /** Take every mount's pages from a registered view namespace, page by page. */
    public function design(string $namespace): self
    {
        return $this->set('design', $namespace);
    }

    /** Render one page, `login` say, from the application's own view. */
    public function template(string $page, string $view): self
    {
        AuthPreset::assertPage($page);

        return $this->set('views.' . $page, $view);
    }

    public function redirects(?string $afterLogin = null, ?string $afterRegistration = null, ?string $afterLogout = null): self
    {
        return $this->setGiven('redirects', [
            'after_login'        => $afterLogin,
            'after_registration' => $afterRegistration,
            'after_logout'       => $afterLogout,
        ]);
    }

    public function codeInput(?string $variant = null, ?string $engine = null): self
    {
        return $this->setGiven('code_input', ['variant' => $variant, 'engine' => $engine]);
    }

    public function botProtection(string $provider): self
    {
        return $this->set('bot_protection.provider', $provider);
    }

    /** Send the forms with fetch and report in toasts. `alpine: false` when your bundle loads Alpine. */
    public function ajax(bool $enabled = true, bool $alpine = true): self
    {
        return $this->set('ajax.enabled', $enabled)->set('ajax.alpine', $alpine);
    }

    public function tailwindCdn(bool $use = true): self
    {
        return $this->set('tailwind_cdn', $use);
    }

    public function rememberFor(int $minutes): self
    {
        return $this->set('session.remember_minutes', $minutes);
    }

    public function hostCookie(bool $use = true): self
    {
        return $this->set('session.host_cookie', $use);
    }

    public function throttle(string $name, int $maxAttempts, int $perIpMaxAttempts, int $decayMinutes = 1): self
    {
        if (! is_array($this->config->get(self::KEY . '.throttles.' . $name))) {
            throw new InvalidArgumentException("laranail/authkit-preset has no throttle [{$name}].");
        }

        return $this->set('throttles.' . $name, [
            'max_attempts'        => $maxAttempts,
            'per_ip_max_attempts' => $perIpMaxAttempts,
            'decay_minutes'       => $decayMinutes,
        ]);
    }

    /** @param array<string, string|null> $values */
    private function setGiven(string $group, array $values): self
    {
        foreach ($values as $key => $value) {
            if ($value !== null) {
                $this->set("{$group}.{$key}", $value);
            }
        }

        return $this;
    }

    private function set(string $key, mixed $value): self
    {
        $this->config->set(self::KEY . '.' . $key, $value);

        return $this;
    }
}
