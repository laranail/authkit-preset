<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Support;

use LogicException;
use InvalidArgumentException;
use Simtabi\Laranail\AuthKit\Support\AuthKitBuilder;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Turns on the account area for one guard: the profile, email, password, security and data pages
 * under one navigation.
 *
 * It writes `laranail.authkit-preset.account.<guard>` and nothing else, so an area declared here
 * and one declared in the config file are the same thing. Call it from a service provider's
 * register(), before the routes load.
 *
 * ```php
 * AuthPreset::account()->path('account')->domain(null)->register();
 * AuthPreset::account('staff')->names('first_name', 'last_name')->register();
 * ```
 */
final class AccountBuilder
{
    private string $path = 'account';

    private ?string $domain = null;

    /** @var list<string> */
    private array $names = ['name'];

    public function __construct(
        private readonly string $guard,
        private readonly Config $config,
    ) {}

    /** Where the pages sit, `/account` unless set. Empty only for a guard with a host of its own. */
    public function path(string $path): self
    {
        $this->path = trim($path, '/');

        return $this;
    }

    /**
     * The host of the pages. Null, the default, is the guard's sign-in host. Any other host than
     * the sign-in one is refused when the routes load, so the session cookie stays host-only.
     */
    public function domain(?string $domain): self
    {
        $this->domain = $domain;

        return $this;
    }

    /** The name columns the profile page edits: `name`, or `first_name` and `last_name`. */
    public function names(string ...$columns): self
    {
        $columns = array_values($columns);

        if ($columns !== ['name'] && $columns !== ['first_name', 'last_name']) {
            throw new InvalidArgumentException('laranail/authkit-preset: account names are either names(\'name\') or names(\'first_name\', \'last_name\').');
        }

        $this->names = $columns;

        return $this;
    }

    public function register(): void
    {
        // The routes are read as the package boots, so an area added later would have no pages.
        // @facade-call-exempt: Static declaration API asks whether boot has passed, retaining nothing.
        if (app()->bound(AuthKitBuilder::BOOTED)) {
            throw new LogicException(sprintf('laranail/authkit-preset: register the [%s] account area from a service provider\'s register(), not boot().', $this->guard));
        }

        $this->config->set('laranail.authkit-preset.account.' . $this->guard, [
            'path'   => $this->path,
            'domain' => $this->domain,
            'names'  => $this->names,
        ]);
    }
}
