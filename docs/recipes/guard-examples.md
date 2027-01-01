# Guard examples

One guard per kind of account, each declared once from a service provider's `register()`.

`registerGuard()` and `gates()` are in AuthKit's next release. On `0.7.0-rc.3` use
`registersImplementation()`, and define the abilities with `Gate::define()` in `boot()`.

## Customers and company staff

Customers keep the `web` guard. Everyone who works for the company signs in on `staff`, and owner,
admin or support is a role on the account, not a guard of its own.

```php
use App\Models\Staff;
use App\Enums\StaffRole;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\AuthKit\Support\GuardSetup;
use Simtabi\Laranail\AuthKit\Preset\Support\GuardBuilder;

public function register(): void
{
    AuthKit::configure()
        ->registerGuard('web', fn (GuardSetup $customers) => $customers->primary())
        ->registerGuard('staff', fn (GuardSetup $staff) => $staff
            ->model(Staff::class)
            ->rememberFor(480)
            ->gates([
                'manage-billing' => [StaffRole::Owner],
                'manage-staff'   => [StaffRole::Owner, StaffRole::Admin],
                'help-customers' => [StaffRole::Owner, StaffRole::Admin, StaffRole::Support],
                'work'           => StaffRole::cases(),
            ])
            ->mount(fn (GuardBuilder $pages) => $pages->prefix('staff/auth')->dashboard('/staff')));
}
```

Staff sign in at `/staff/auth/login`, customers at `/auth/login`. The gates pass for a `Staff`
account with a listed role and for nobody else.

## A second guard on its own host

A guard answers at a bare `/auth` only on a domain of its own, because the primary guard is already
there:

```php
->registerGuard('admin', fn (GuardSetup $admin) => $admin
    ->model(Admin::class)
    ->mount(fn (GuardBuilder $pages) => $pages->domain('admin.example.com')->prefix('auth')))
```

## Require a verified email address

The model implements `MustVerifyEmail`. The dashboard and account pages then need a verified
address; sign-in and the verification pages stay open.

```php
->registerGuard('partner', fn (GuardSetup $partner) => $partner
    ->model(Partner::class)
    ->mount(fn (GuardBuilder $pages) => $pages->prefix('partner/auth')->requireVerifiedEmail()))
```

## Protect your own routes

Name the guard in both places, or the ability is asked about the default guard's user:

```php
Route::middleware(['web', 'auth:staff', 'laranail-authkit-can:staff,manage-billing'])
    ->get('staff/billing', BillingController::class);
```

Every page of a mount already runs through the `web` middleware group. Your own routes need it for
sessions and CSRF protection, as `routes/web.php` gives it to you.

## Without the chain

```php
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

public function register(): void
{
    AuthPreset::addGuard('admin')
        ->model(Admin::class)
        ->prefix('admin/auth')
        ->dashboard('/admin')
        ->register();
}
```

This declares the same guard and mount, without gates. Call it from `register()`; from `boot()` it
is refused, because the pages are already mounted.

## Tables to create

Each extra guard needs its users table and a reset token table, `<guard>_password_reset_tokens`.
The users table carries the columns your model needs, including `two_factor_method` when two-factor
sign-in is on, and the role column when the guard has gates.

```php
Schema::create('staff_password_reset_tokens', function (Blueprint $table): void {
    $table->string('email')->primary();
    $table->string('token');
    $table->timestamp('created_at')->nullable();
});
```

## What is refused

| Declaration | Why |
|---|---|
| a model, provider or reset table another guard uses | accounts or reset tokens would be shared |
| an ability already declared | one definition would replace the other |
| two mounts on one host and prefix | one sign-in page would answer for the other |
| `auth`, `verified` or `password.confirm` in `middleware()` | the sign-in page would need a signed-in user |
| `requireVerifiedEmail()` on a model without `MustVerifyEmail` | nothing would be checked |

Keep `role` out of the model's fillable attributes: whoever can set it grants themselves the
abilities.

---

[← Docs index](../../README.md#documentation)
