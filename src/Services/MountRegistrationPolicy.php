<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Services;

use Simtabi\Laranail\AuthKit\Enums\RegistrationPath;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Contracts\RegistrationPolicyInterface;

/**
 * Closes registration on an additional guard mount that has not opted in.
 *
 * It wraps whichever policy is bound, so it can only refuse. Leaving the routes out is not enough:
 * a published copy of the route files still mounts them, and authkit-social-login creates accounts
 * from its own callback on every mount.
 */
final readonly class MountRegistrationPolicy implements RegistrationPolicyInterface
{
    public function __construct(private RegistrationPolicyInterface $policy) {}

    public function allows(RegistrationPath $path, ?string $email = null): bool
    {
        return AuthPreset::currentRouteAllowsRegistration() && $this->policy->allows($path, $email);
    }
}
