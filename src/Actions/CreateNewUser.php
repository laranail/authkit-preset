<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Actions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\AuthKit\Support\UserModelResolver;
use Simtabi\Laranail\AuthKit\Actions\CreateNewUser as AuthKitCreateNewUser;

/**
 * Fortify's registration action, resolved against the active mount's user population.
 *
 * AuthKit's action resolves its model from the primary identity configuration. On an additional
 * mount whose guard has its own provider/model, registration must validate uniqueness against and
 * create a record in that population instead. The core action is delegated to unchanged after
 * pointing its model resolver at the mount's provider for the duration of the call.
 */
final class CreateNewUser implements CreatesNewUsers
{
    public function __construct(
        private AuthKitCreateNewUser $core,
        private Repository $config,
    ) {}

    /** @param array<string, mixed> $input */
    public function create(array $input): Authenticatable
    {
        $guard = AuthPreset::guardForCurrentRoute();
        $model = AuthPreset::modelForGuard($guard);

        if ($guard === AuthPreset::guard() || $model === null || $model === UserModelResolver::resolve()) {
            return $this->core->create($input);
        }

        $configured = $this->config->get('laranail.authkit.user_model');

        $this->config->set('laranail.authkit.user_model', $model);

        try {
            return $this->core->create($input);
        } finally {
            $this->config->set('laranail.authkit.user_model', $configured);
        }
    }
}
