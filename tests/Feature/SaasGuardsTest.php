<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Simtabi\Laranail\AuthKit\Support\GuardSetup;
use Simtabi\Laranail\AuthKit\Preset\Support\GuardBuilder;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;

/** The guide's SaaS example: customers on `web`, everyone who works for the company on `staff`. */
enum SaasStaffRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Manager = 'manager';
    case Employee = 'employee';
    case Support = 'support';
}

final class SaasStaff extends Illuminate\Foundation\Auth\User
{
    use Illuminate\Notifications\Notifiable;

    protected $table = 'staff';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['role' => SaasStaffRole::class, 'password' => 'hashed'];
    }
}

/** Which roles hold which ability. */
const SAAS_ABILITIES = [
    'manage-billing' => [SaasStaffRole::Owner],
    'manage-staff'   => [SaasStaffRole::Owner, SaasStaffRole::Admin],
    'manage-team'    => [SaasStaffRole::Owner, SaasStaffRole::Admin, SaasStaffRole::Manager],
    'help-customers' => [SaasStaffRole::Owner, SaasStaffRole::Admin, SaasStaffRole::Support],
    'work'           => [SaasStaffRole::Owner, SaasStaffRole::Admin, SaasStaffRole::Manager, SaasStaffRole::Employee, SaasStaffRole::Support],
];

trait SaasGuardsEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);

        AuthKit::configure()
            ->registersImplementation('web', static fn (GuardSetup $customers) => $customers->primary())
            ->registersImplementation('staff', static fn (GuardSetup $staff) => $staff
                ->model(SaasStaff::class)
                ->rememberFor(480)
                ->mount(static fn (GuardBuilder $pages) => $pages->prefix('staff/auth')->dashboard('/staff')));
    }
}

uses(SaasGuardsEnvironment::class);

beforeEach(function (): void {
    Schema::create('staff', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('email')->unique();
        $table->timestamp('email_verified_at')->nullable();
        $table->string('password');
        $table->string('role');
        $table->string('two_factor_method')->default('none');
        $table->rememberToken();
        $table->timestamps();
    });

    foreach (SAAS_ABILITIES as $ability => $roles) {
        Gate::define($ability, static fn (SaasStaff $staff): bool => in_array($staff->role, $roles, true));

        Route::middleware(['web', 'auth:staff', "laranail-authkit-can:staff,{$ability}"])
            ->get("staff/{$ability}", static fn (): string => 'ok');
    }
});

function saasStaff(SaasStaffRole $role): SaasStaff
{
    return SaasStaff::query()->create([
        'name'              => ucfirst($role->value),
        'email'             => $role->value . '@example.com',
        'email_verified_at' => now(),
        'password'          => TestCredentials::password('staff'),
        'role'              => $role,
    ]);
}

it('defines the two guards', function (): void {
    expect(config('auth.guards.web.provider'))->toBe('users')
        ->and(config('auth.guards.staff'))->toBe(['driver' => 'session', 'provider' => 'staff', 'remember' => 480])
        ->and(config('auth.providers.staff.model'))->toBe(SaasStaff::class)
        ->and(config('auth.passwords.staff.table'))->toBe('staff_password_reset_tokens')
        ->and(AuthKit::guard())->toBe('web');
});

it('signs each role in on the staff guard only, and grants what the role holds', function (SaasStaffRole $role): void {
    saasStaff($role);

    $this->post('staff/auth/login', ['email' => $role->value . '@example.com', 'password' => TestCredentials::password('staff')])
        ->assertRedirect('/staff');

    $this->assertAuthenticated('staff');
    $this->assertGuest('web');

    foreach (SAAS_ABILITIES as $ability => $roles) {
        $this->get("staff/{$ability}")->assertStatus(in_array($role, $roles, true) ? 200 : 403);
    }
})->with(SaasStaffRole::cases());

it('keeps customers and staff out of each other\'s door', function (): void {
    saasStaff(SaasStaffRole::Owner);
    User::query()->create(['name' => 'Cus', 'email' => 'customer@example.com', 'password' => TestCredentials::password('customer')]);

    $this->post('staff/auth/login', ['email' => 'customer@example.com', 'password' => TestCredentials::password('customer')]);
    $this->assertGuest('staff');

    $this->post('auth/login', ['email' => 'owner@example.com', 'password' => TestCredentials::password('staff')]);
    $this->assertGuest('web');
});

it('does not let a signed-in customer into a staff route', function (): void {
    $customer = User::query()->create(['name' => 'Cus', 'email' => 'customer@example.com', 'password' => TestCredentials::password('customer')]);

    $this->actingAs($customer, 'web')->get('staff/work')->assertRedirect();
    $this->assertGuest('staff');
});

it('offers staff no self-registration', function (): void {
    $this->post('staff/auth/register', [
        'name'                  => 'Mallory',
        'email'                 => 'mallory@example.com',
        'password'              => TestCredentials::password(),
        'password_confirmation' => TestCredentials::password(),
    ])->assertNotFound();

    expect(SaasStaff::query()->count())->toBe(0)
        ->and(User::query()->where('email', 'mallory@example.com')->exists())->toBeFalse();
});
