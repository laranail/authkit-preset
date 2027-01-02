<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;

/** A user whose address must be verified, as the account area requires. */
class VerifiedUser extends User implements MustVerifyEmail
{
    protected $table = 'users';
}
