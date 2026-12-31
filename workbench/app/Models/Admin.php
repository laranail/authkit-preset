<?php

declare(strict_types=1);

namespace Workbench\App\Models;

/**
 * A second user population for multi-guard tests. It lives in its own table so its ids can overlap
 * the primary `User` population's ids without being the same account.
 */
class Admin extends User
{
    protected $table = 'admins';
}
