<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Support;

use Closure;

/**
 * Declares several guards in one chain. Each is registered as soon as its closure returns, so there
 * is no closing call to forget.
 *
 * ```php
 * AuthPreset::registerGuard()
 *     ->for('admin', fn (GuardBuilder $admin) => $admin->model(Admin::class)->prefix('admin/auth'))
 *     ->for('staff', fn (GuardBuilder $staff) => $staff->model(Staff::class)->prefix('staff/auth'));
 * ```
 */
final class GuardRegistrar
{
    /** @param Closure(GuardBuilder): mixed $define */
    public function for(string $guard, Closure $define): self
    {
        $builder = AuthPreset::addGuard($guard);
        $define($builder);
        $builder->register();

        return $this;
    }
}
