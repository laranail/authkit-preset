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
    ->requireVerifiedEmail()       // Admin must implement MustVerifyEmail
    ->register();
```

## Several guards in one chain

Declare them all on AuthKit's chain, one `registerGuard()` each:

```php
AuthKit::configure()
    ->registerGuard('admin', fn (GuardSetup $admin) => $admin
        ->model(Admin::class)
        ->mount(fn (GuardBuilder $pages) => $pages->prefix('admin/auth')->dashboard('/admin')))
    ->registerGuard('staff', fn (GuardSetup $staff) => $staff
        ->model(Staff::class)
        ->mount(fn (GuardBuilder $pages) => $pages->domain('staff.example.com')->prefix('auth')));
```

Declare guards in `register()`. The mounts are read as the package boots, so one added from `boot()`
would have no pages, and is refused.

## Paths, and the `web` middleware group

Each guard's pages sit under its `prefix()`, `<guard>/auth` unless set. A guard can answer at a bare
`/auth` only on a `domain()` of its own, because the primary guard is already there. Two mounts on one
host and prefix are refused at boot.

Every mount runs through the `web` middleware group, which carries sessions and CSRF protection.
That is the group, not the `web` guard: no guard needs the `web` guard to exist beside it.

## Middleware and verified addresses

`middleware()` covers every route of the mount, sign-in included, so `auth`, `verified` and
`password.confirm` are refused there. The account pages already require a signed-in user and, where
it matters, a confirmed password. `requireVerifiedEmail()` adds `verified` to the mount's dashboard
and account pages, and sends an unverified user to that mount's own notice. Your own pages, such as
`/admin`, still need their own `auth:admin` and `verified` middleware.

Roles and abilities are declared with AuthKit's `gates()` on the guard, described in AuthKit's
extending guide.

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
| `requireVerifiedEmail()` | the dashboard and account pages need a verified address |
| `dashboard()` | where the guard lands after signing in |
| `registration()`, `rememberFor()` | open sign-up, "remember me" minutes |
| `sessionPaths()`, `sharedSession()` | the session, below |
| `impersonates()` | impersonation, below |

## Inside AuthKit's chain

`AuthKit::configure()->registerGuard()` describes a guard once; `mount()` adds its pages,
handing you the same builder with the model, provider and reset table already set:

```php
AuthKit::configure()->registerGuard('admin', fn (GuardSetup $admin) => $admin
    ->model(Admin::class)
    ->mount(fn (GuardBuilder $mount) => $mount->prefix('admin/auth')->dashboard('/admin')));
```

Do not call `register()` yourself there. The primary guard cannot be mounted this way.

## Where guards are defined

A guard can come from four places. All of them end up as ordinary `auth.*` config.

| Where | Use it for |
|---|---|
| `config/auth.php` | guards your application already has |
| `AuthKit::configure()->registerGuard()` in a provider's `register()` | one call per kind of user; `mount()` adds its pages |
| `AuthPreset::addGuard()` in a provider's `register()` | the same, for an application that does not use the chain |
| `guards` in `config/laranail/authkit-preset.php` | mounting pages for a guard `config/auth.php` already defines |

## Example: a SaaS with staff and customers

A guard is a separate set of accounts with its own sign-in. A role is what an account may do. Give
customers one guard and everyone who works for the company another, then express owner, admin,
manager, employee and support as roles on the staff accounts. One guard per role would mean one user
table, one sign-in page and one password broker for each, and a promotion would move a person between
tables.

| Who | Guard | Role |
|---|---|---|
| Customer | `web` | none |
| Owner, admin, manager, employee, support | `staff` | a column on `staff` |

```php
enum StaffRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Manager = 'manager';
    case Employee = 'employee';
    case Support = 'support';
}

final class Staff extends \Illuminate\Foundation\Auth\User
{
    use Notifiable;

    protected $table = 'staff';

    protected $fillable = ['name', 'email', 'password'];   // never `role`

    protected function casts(): array
    {
        return ['role' => StaffRole::class, 'password' => 'hashed'];
    }
}
```

The guards, in your provider:

```php
public function register(): void
{
    AuthKit::configure()
        ->registerGuard('web', fn (GuardSetup $customers) => $customers->primary())
        ->registerGuard('staff', fn (GuardSetup $staff) => $staff
            ->model(Staff::class)
            ->rememberFor(480)
            ->mount(fn (GuardBuilder $pages) => $pages->prefix('staff/auth')->dashboard('/staff')));
}
```

The roles, as abilities, on the staff guard:

```php
->registerGuard('staff', fn (GuardSetup $staff) => $staff
    ->model(Staff::class)
    ->gates([
        'manage-billing' => [StaffRole::Owner],
        'manage-staff'   => [StaffRole::Owner, StaffRole::Admin],
        'manage-team'    => [StaffRole::Owner, StaffRole::Admin, StaffRole::Manager],
        'help-customers' => [StaffRole::Owner, StaffRole::Admin, StaffRole::Support],
        'work'           => StaffRole::cases(),
    ]))
```

More cases: [guard examples](recipes/guard-examples.md).

The routes. Name the guard in both middleware, or the ability is asked about the wrong user:

```php
Route::middleware(['web', 'auth:staff', 'laranail-authkit-can:staff,manage-billing'])
    ->get('staff/billing', BillingController::class);
```

You still write two migrations: the `staff` table (with `role` and `two_factor_method`) and
`staff_password_reset_tokens`. Create staff accounts from a command or an admin screen, as this mount
offers no sign-up. To let support sign in as a customer, add `impersonates('web')` to the mount; that
puts both guards in one session, see [Impersonation](#impersonation).

If your customers have their own owners and members (a team or workspace), those are roles inside
the customer guard, scoped to the team, not more guards.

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

## Per-guard settings

Security policy goes on AuthKit's guard, because the API obeys it too. Page settings go on the mount:

```php
AuthKit::configure()
    ->registerGuard('staff', fn (GuardSetup $staff) => $staff
        ->model(Staff::class)
        ->requireTwoFactor()
        ->sessionTimeouts(idleMinutes: 15, absoluteMinutes: 480)
        ->lockout(maxAttempts: 5, minutes: 30)
        ->maxSessions(2)
        ->mount(fn (GuardBuilder $pages) => $pages
            ->captcha()
            ->throttle('login', maxAttempts: 5, perIpMaxAttempts: 5)
            ->branding(name: 'Back office', primaryColor: '#111827')
            ->template('login', 'staff.sign-in')));
```

- `captcha()` asks on this mount's guest forms even when the `bot-protection` feature is off;
  `captcha(false)` leaves it off this mount when the feature is on. It is refused while AuthKit's own
  Turnstile is on, which would ask twice.
- `throttle()` takes any name under `throttles` in `config/laranail/authkit-preset.php`:
  `login`, `register`, `password_email`, `password_reset`, `passkey`, `verification`,
  `email_change`, `password_confirmation`, `password_update` and the `two_factor_*` ones. The
  sign-in pages have no account to count, so `perIpMaxAttempts` decides there. Each mount counts on
  its own.
- `design()` takes the pages from a registered view namespace, for every mount
  (`AuthKit::configure()->preset(fn (PresetSetup $preset) => $preset->design(...))`) or for one. A page the namespace lacks keeps this
  package's, and a page named with `template()` wins over it. A name nobody registered is an error.
- `branding()` replaces only what it is given; `template()` takes the page names
  `PresetSetup::template()` does.

## Requiring two-factor

`requireTwoFactor()` on AuthKit's chain, or inside one `registerGuard()`, covers this package's
pages as well as the API. The two-factor pages are mounted for that guard even when the
`two-factor-authentication` feature is off.

- An account without a factor is sent to enrol, and can reach nothing else but sign-out.
- A session that holds a factor it never answered, such as one restored by a remember-me cookie, is
  signed out, so the next sign-in asks for the code.
- A passkey sign-in counts as both factors.

Put the same check on your own pages, including a mount's dashboard outside this package:

```php
Route::middleware(['web', 'auth:staff', 'laranail-authkit-preset-two-factor'])->get('/staff', StaffDashboard::class);
```

The guard's model needs AuthKit's two-factor columns; see the installer's two-factor step.

[← Docs index](../README.md#documentation)
