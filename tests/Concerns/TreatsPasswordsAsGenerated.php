<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Contracts\Auth\Authenticatable;
use Simtabi\Laranail\AuthKit\Contracts\ChosenPasswordsInterface;

/**
 * Records every account's password as never chosen, as a provider-created account's is. AuthKit
 * confirms such an account, and no other by default, with an emailed code.
 */
trait TreatsPasswordsAsGenerated
{
    protected function treatPasswordsAsGenerated(): void
    {
        $this->app->instance(ChosenPasswordsInterface::class, new class implements ChosenPasswordsInterface
        {
            public function record(Authenticatable $user): void {}

            public function forget(Authenticatable $user): void {}

            public function chosen(Authenticatable $user): ?bool
            {
                return false;
            }
        });
    }
}
