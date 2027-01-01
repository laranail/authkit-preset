<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Workbench\App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\AuthKit\Contracts\BrowserSessionsInterface;

/**
 * The devices page: the browsers signed in to the account, and signing out one of them or a chosen
 * few, through AuthKit's `BrowserSessionsInterface`. Sessions are named by handle, never by id.
 */
trait BrowserSessionsPageEnvironment
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        // AuthKit lists sessions only from the database driver, which is the one that keeps the rows.
        $app['config']->set('session.driver', 'database');
    }
}

uses(BrowserSessionsPageEnvironment::class);

function seedDevice(int|string $userId, string $agent): string
{
    $id = Str::random(40);

    DB::table('sessions')->insert([
        'id' => $id, 'user_id' => $userId, 'ip_address' => '203.0.113.7', 'user_agent' => $agent, 'payload' => '', 'last_activity' => now()->subHour()->getTimestamp(),
    ]);

    return $id;
}

function deviceHandle(User $user, string $sessionId): string
{
    return (string) app(BrowserSessionsInterface::class)->forUser($user)->firstWhere('id', $sessionId)?->handle;
}

beforeEach(function (): void {
    $this->user = User::factory()->create(['password' => Hash::make(TestCredentials::password())]);

    // This browser: the request below carries this session id in its cookie.
    $this->current = seedDevice($this->user->getKey(), 'ThisBrowser/1.0');
    $this->phone = seedDevice($this->user->getKey(), 'Phone/1.0');
    $this->laptop = seedDevice($this->user->getKey(), 'Laptop/1.0');

    $this->other = User::factory()->create(['email' => 'kofi@example.com']);
    $this->theirs = seedDevice($this->other->getKey(), 'Theirs/1.0');
});

/** Signed in, on the browser whose session is `$this->current`, with the password freshly confirmed. */
function onThisBrowser(Tests\TestCase $test, bool $confirmed = true): Tests\TestCase
{
    $test->withCookie((string) config('session.cookie'), $test->current);

    if ($confirmed) {
        $test->withSession(['auth.password_confirmed_at' => time()]);
    }

    return $test->actingAs($test->user);
}

it('lists this account\'s browsers by handle, never by id, and marks this one', function (): void {
    $currentHandle = deviceHandle($this->user, $this->current);
    $response = onThisBrowser($this)->get(route('user-sessions.index'))->assertOk();

    $response->assertSee('Phone/1.0')
        ->assertSee('Laptop/1.0')
        ->assertSee(deviceHandle($this->user, $this->phone))
        ->assertSee(__('laranail/authkit-preset::messages.devices.this_device'))
        ->assertDontSee('Theirs/1.0')
        ->assertDontSee($currentHandle);

    foreach ([$this->current, $this->phone, $this->laptop, $this->theirs] as $id) {
        $response->assertDontSee($id);
    }
});

it('signs out one device from its own row', function (): void {
    onThisBrowser($this)->from(route('user-sessions.index'))
        ->delete(route('user-sessions.destroy'), ['handles' => [deviceHandle($this->user, $this->phone)]])
        ->assertRedirect(route('user-sessions.index'))
        ->assertSessionHas('status', 'devices-signed-out')
        ->assertSessionHas('signed_out', 1);

    expect(DB::table('sessions')->pluck('id')->all())
        ->not->toContain($this->phone)
        ->toContain($this->laptop, $this->current, $this->theirs);
});

it('signs out the selected devices together, and says how many', function (): void {
    $handles = [deviceHandle($this->user, $this->phone), deviceHandle($this->user, $this->laptop)];

    onThisBrowser($this)->from(route('user-sessions.index'))
        ->delete(route('user-sessions.destroy'), ['handles' => $handles])
        ->assertSessionHas('signed_out', 2);

    expect(DB::table('sessions')->pluck('id')->all())->not->toContain($this->phone)->not->toContain($this->laptop);

    onThisBrowser($this)->get(route('user-sessions.index'))->assertSee('Signed out 2 devices.');
});

it('asks for the password before showing or signing out devices', function (): void {
    onThisBrowser($this, confirmed: false)->get(route('user-sessions.index'))->assertRedirect(route('password.confirm'));

    onThisBrowser($this, confirmed: false)
        ->delete(route('user-sessions.destroy'), ['handles' => [deviceHandle($this->user, $this->phone)]])
        ->assertRedirect(route('password.confirm'));

    expect(DB::table('sessions')->pluck('id')->all())->toContain($this->phone);
});

it('cannot sign out this browser or another account\'s, even with their handles', function (): void {
    $token = $this->user->fresh()->getRememberToken();

    onThisBrowser($this)->from(route('user-sessions.index'))
        ->delete(route('user-sessions.destroy'), ['handles' => [deviceHandle($this->other, $this->theirs), deviceHandle($this->user, $this->current)]])
        ->assertSessionHas('signed_out', 0);

    expect(DB::table('sessions')->pluck('id')->all())->toContain($this->theirs, $this->current)
        ->and($this->user->fresh()->getRememberToken())->toBe($token);
});

it('cycles the remember token, so a signed-out browser cannot sign straight back in', function (): void {
    $token = $this->user->fresh()->getRememberToken();

    onThisBrowser($this)->delete(route('user-sessions.destroy'), ['handles' => [deviceHandle($this->user, $this->phone)]]);

    expect($this->user->fresh()->getRememberToken())->not->toBe($token)->not->toBeEmpty();
});

it('refuses anything that is not a handle', function (): void {
    onThisBrowser($this)->from(route('user-sessions.index'))
        ->delete(route('user-sessions.destroy'), ['handles' => [$this->phone]])
        ->assertSessionHasErrors('handles.0');

    expect(DB::table('sessions')->pluck('id')->all())->toContain($this->phone);
});

it('says so when sessions are not kept in the database', function (): void {
    config(['session.driver' => 'array']);

    $this->withSession(['auth.password_confirmed_at' => time()])->actingAs($this->user)
        ->get(route('user-sessions.index'))
        ->assertOk()
        ->assertSee(__('laranail/authkit-preset::messages.devices.unsupported'))
        ->assertDontSee('Phone/1.0');
});

it('links the devices page from the menu', function (): void {
    onThisBrowser($this)->get(route('dashboard'))->assertSee(route('user-sessions.index'), escape: false);
});

it('signs out every other browser at once and keeps this one', function (): void {
    $token = $this->user->fresh()->getRememberToken();

    onThisBrowser($this)->from(route('user-sessions.index'))
        ->delete(route('user-sessions.others.destroy'))
        ->assertRedirect(route('user-sessions.index'))
        ->assertSessionHas('signed_out', 2);

    expect(DB::table('sessions')->where('user_id', $this->user->getKey())->whereIn('id', [$this->phone, $this->laptop])->count())->toBe(0)
        ->and(DB::table('sessions')->where('id', $this->theirs)->count())->toBe(1)
        ->and($this->user->fresh()->getRememberToken())->not->toBe($token);

    $this->assertAuthenticatedAs($this->user);
});

it('signs out everywhere, this browser included', function (): void {
    $token = $this->user->fresh()->getRememberToken();

    onThisBrowser($this)->delete(route('user-sessions.all.destroy'))->assertRedirect('/');

    expect(DB::table('sessions')->whereIn('id', [$this->phone, $this->laptop])->count())->toBe(0)
        ->and(DB::table('sessions')->where('id', $this->theirs)->count())->toBe(1)
        ->and($this->user->fresh()->getRememberToken())->not->toBe($token);

    $this->assertGuest();
});

it('asks for the password before signing out everywhere', function (string $route): void {
    onThisBrowser($this, confirmed: false)->delete(route($route))->assertRedirect(route('password.confirm'));

    expect(DB::table('sessions')->where('id', $this->phone)->count())->toBe(1);
})->with(['user-sessions.others.destroy', 'user-sessions.all.destroy']);

it('offers both on the page', function (): void {
    onThisBrowser($this)->get(route('user-sessions.index'))
        ->assertSee(route('user-sessions.others.destroy'), escape: false)
        ->assertSee(route('user-sessions.all.destroy'), escape: false);
});
