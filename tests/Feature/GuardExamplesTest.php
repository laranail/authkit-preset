<?php

declare(strict_types=1);

use Laravel\Fortify\Features;
use Workbench\App\Models\User;
use Workbench\App\Models\Admin;
use Illuminate\Support\Facades\Gate;
use Simtabi\Laranail\AuthKit\Support\AuthKit;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Simtabi\Laranail\AuthKit\Support\GuardSetup;
use Simtabi\Laranail\AuthKit\Support\AuthKitBuilder;
use Simtabi\Laranail\AuthKit\Preset\Support\GuardBuilder;

/** The declarations of docs/recipes/guard-examples.md, run together. */
enum ExampleRole: string
{
    case Owner = 'owner';
    case Support = 'support';
}

final class ExampleStaff extends Illuminate\Foundation\Auth\User
{
    protected $table = 'staff';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['role' => ExampleRole::class];
    }
}

final class ExamplePartner extends Illuminate\Foundation\Auth\User implements MustVerifyEmail
{
    protected $table = 'partners';
}

trait GuardExamplesEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('fortify.features', [...$app['config']->get('fortify.features', []), Features::emailVerification()]);

        if (! method_exists(AuthKitBuilder::class, 'registerGuard')) {
            return;
        }

        AuthKit::configure()
            ->registerGuard('web', static fn (GuardSetup $customers) => $customers->primary())
            ->registerGuard('staff', static fn (GuardSetup $staff) => $staff
                ->model(ExampleStaff::class)
                ->rememberFor(480)
                ->gates(['manage-billing' => [ExampleRole::Owner], 'work' => ExampleRole::cases()])
                ->mount(static fn (GuardBuilder $pages) => $pages->prefix('staff/auth')->dashboard('/staff')))
            ->registerGuard('admin', static fn (GuardSetup $admin) => $admin
                ->model(Admin::class)
                ->mount(static fn (GuardBuilder $pages) => $pages->domain('admin.example.com')->prefix('auth')))
            ->registerGuard('partner', static fn (GuardSetup $partner) => $partner
                ->model(ExamplePartner::class)
                ->mount(static fn (GuardBuilder $pages) => $pages->prefix('partner/auth')->requireVerifiedEmail()));
    }
}

uses(GuardExamplesEnvironment::class);

beforeEach(function (): void {
    if (! method_exists(AuthKitBuilder::class, 'registerGuard')) {
        $this->markTestSkipped('Needs the AuthKit release with registerGuard() and gates().');
    }
});

it('mounts each guard where the examples say', function (): void {
    expect(route('laranail-auth.staff.login', absolute: false))->toBe('/staff/auth/login')
        ->and(route('laranail-auth.login', absolute: false))->toBe('/auth/login')
        ->and(route('laranail-auth.admin.login'))->toBe('http://admin.example.com/auth/login')
        ->and(route('laranail-auth.partner.login', absolute: false))->toBe('/partner/auth/login');
});

it('passes the staff gates for a listed staff role only', function (): void {
    $owner = (new ExampleStaff)->forceFill(['id' => 1, 'role' => ExampleRole::Owner]);
    $support = (new ExampleStaff)->forceFill(['id' => 2, 'role' => ExampleRole::Support]);
    $customer = (new User)->forceFill(['id' => 1, 'role' => 'owner']);

    expect(Gate::forUser($owner)->allows('manage-billing'))->toBeTrue()
        ->and(Gate::forUser($support)->allows('manage-billing'))->toBeFalse()
        ->and(Gate::forUser($support)->allows('work'))->toBeTrue()
        ->and(Gate::forUser($customer)->allows('work'))->toBeFalse();
});

it('holds an unverified partner at their notice', function (): void {
    $partner = (new ExamplePartner)->forceFill(['id' => 3, 'email' => 'partner@example.com']);

    $this->actingAs($partner, 'partner')->get('/partner/auth/dashboard')
        ->assertRedirect(route('laranail-auth.partner.verification.notice'));
});
