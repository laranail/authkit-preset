<?php

declare(strict_types=1);

namespace Simtabi\Laranail\AuthKit\Preset\Http\Controllers\Concerns;

use LogicException;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Resolves the signed-in user and says out loud that it cannot be null.
 *
 * Every route that reaches these controllers sits behind `auth:<guard>` (routes/web-mount.php), so
 * `$request->user()` cannot return null there -- but it is typed `?Authenticatable`, and nothing in
 * the code said the routes guarantee otherwise. The one way the null can arise is a route registered
 * without that middleware, which is a packaging mistake rather than an unauthenticated request: it
 * fails as a 500 naming the route, not as a 401 that would present it as a credentials problem.
 *
 * The guard is a parameter, never a default, so each call site resolves through exactly the guard it
 * resolved through before. This mirrors `laranail/authkit`'s trait of the same name, which this
 * package cannot use while it still installs AuthKit releases that predate it.
 */
trait ResolvesAuthenticatedUser
{
    protected function authenticatedUser(Request $request, ?string $guard = null): Authenticatable
    {
        $user = $request->user($guard);

        if (! $user instanceof Authenticatable) {
            throw new LogicException(sprintf(
                'laranail/authkit-preset expected an authenticated user on [%s]. The route must be '
                . 'registered behind authentication middleware; see docs/route-configuration.md.',
                $request->route()?->getName() ?? $request->path(),
            ));
        }

        return $user;
    }

    /**
     * The same user, where the collaborator being called persists it.
     *
     * AuthKit's `EmailChange` is typed against `Model` because it writes and saves. Checking here
     * means a non-Eloquent user fails with a message naming the requirement rather than as a
     * TypeError inside that service.
     */
    protected function authenticatedUserModel(Request $request, ?string $guard = null): Authenticatable&Model
    {
        $user = $this->authenticatedUser($request, $guard);

        if (! $user instanceof Model) {
            throw new LogicException(sprintf(
                'laranail/authkit-preset needs the authenticated user to be an Eloquent model; [%s] is not one.',
                $user::class,
            ));
        }

        return $user;
    }
}
