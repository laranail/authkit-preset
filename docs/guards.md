# Guards

Declare a second kind of user once, with its own accounts, reset table, mount and session.

## Declaring a guard

Call the builder from a service provider's `register()`:

```php
use App\Models\Admin;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

AuthPreset::addGuard('admin')
    ->model(Admin::class)          // the model names the user table
    ->prefix('admin/auth')
    ->dashboard('/admin')
    ->middleware(['verified'])
    ->register();
```

`register()` writes `auth.guards.admin`, `auth.providers.admins`, `auth.passwords.admins` and
`laranail.authkit-preset.guards.admin`. Create the reset table in a migration of your own; it is
`admin_password_reset_tokens` unless `resetTable()` names another:

```php
Schema::create('admin_password_reset_tokens', function (Blueprint $table): void {
    $table->string('email')->primary();
    $table->string('token');
    $table->timestamp('created_at')->nullable();
});
```

It refuses the primary guard, and a model, provider or reset table another guard already uses.

| Method | Sets |
|---|---|
| `provider()`, `resetTable()` | provider and broker names, token table |
| `prefix()`, `routeName()`, `domain()` | where the mount answers |
| `middleware()` | middleware for this mount's routes only |
| `dashboard()` | where the guard lands after signing in |
| `registration()`, `rememberFor()` | open sign-up, "remember me" minutes |
| `sessionPaths()`, `sharedSession()` | the session, below |
| `impersonates()` | impersonation, below |

## Inside AuthKit's chain

`AuthKit::configure()->registersImplementation()` describes a guard once; `mount()` adds its pages,
handing you the same builder with the model, provider and reset table already set:

```php
AuthKit::configure()->registersImplementation('admin', fn (GuardSetup $admin) => $admin
    ->model(Admin::class)
    ->mount(fn (GuardBuilder $mount) => $mount->prefix('admin/auth')->dashboard('/admin')));
```

Do not call `register()` yourself there. The primary guard cannot be mounted this way.

## Sessions

A guard declared on the main host has a session cookie of its own, `<session.cookie>_<guard>`, on
its prefix and its dashboard path. Put the guard's other pages under those paths or list them with
`sessionPaths()`: elsewhere the guard reads as signed out. A guard with its own `domain()` needs no
second cookie, and `sharedSession()` keeps one session for all guards. A mount written in the config
file takes a `session_paths` list.

The `XSRF-TOKEN` cookie keeps one name, so script requests from two guards open in one browser can
be refused with 419. Forms are not affected.

## Impersonation

Install [`laranail/impersonator`](https://github.com/laranail/impersonator), then say which guard may
impersonate which, and who may:

```php
AuthPreset::addGuard('admin')->model(Admin::class)->impersonates('web')->register();

Gate::define('impersonate', fn (Admin $admin, User $user): bool => $admin->is_support);
```

Without the gate nobody may. The two guards share a session and a host. While impersonating, routes
that change the account and the two-factor pages answer 403, and the preset's layout shows the
banner; add `<x-laranail-impersonator::banner />` to your own layouts.

---

[← Docs index](../README.md#documentation)
