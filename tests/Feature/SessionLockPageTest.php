<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\TreatsPasswordsAsGenerated;
use Simtabi\Laranail\AuthKit\Notifications\OneTimeCode;
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;
use Simtabi\Laranail\Package\Tools\Testing\TestCredentials;
use Simtabi\Laranail\AuthKit\Preset\Http\Middleware\RequireUnlockedSession;

/**
 * AuthKit's session lock, for a browser: an idle or locked browser stays signed in, goes to the lock
 * page, and comes back to what it asked for once the password, or an emailed code, unlocks it.
 */
function sentUnlockCode(): string
{
    $code = null;

    Notification::assertSentOnDemand(OneTimeCode::class, function (OneTimeCode $notification) use (&$code): bool {
        $code = $notification->code;

        return true;
    });

    return (string) $code;
}

uses(TreatsPasswordsAsGenerated::class);

beforeEach(function (): void {
    Notification::fake();
    cache()->flush();
    $this->treatPasswordsAsGenerated();

    $this->user = User::factory()->create(['password' => Hash::make(TestCredentials::password())]);
});

it('sends a locked browser to the lock page, and back to the page it asked for once unlocked', function (): void {
    $this->actingAs($this->user)->post(route('user-lock.store'))->assertRedirect(route('user-lock.show'));

    $this->actingAs($this->user)->get(route('user-password.edit'))->assertRedirect(route('user-lock.show'));
    $this->actingAs($this->user)->get(route('user-lock.show'))
        ->assertOk()
        ->assertSee(route('user-lock.unlock'), escape: false)
        ->assertSee(route('user-lock.code'), escape: false);

    $this->actingAs($this->user)->post(route('user-lock.unlock'), ['password' => TestCredentials::password()])
        ->assertRedirect(route('user-password.edit'))
        ->assertSessionHasNoErrors();

    $this->actingAs($this->user)->get(route('user-password.edit'))->assertOk();
    $this->assertAuthenticatedAs($this->user);
});

it('locks a browser left idle for longer than AuthKit allows', function (): void {
    config(['laranail.authkit.sessions.idle_lock_minutes' => 5]);

    $this->actingAs($this->user)->get(route('dashboard'))->assertOk();

    $this->travel(4)->minutes();
    $this->actingAs($this->user)->get(route('dashboard'))->assertOk();

    $this->travel(6)->minutes();
    $this->actingAs($this->user)->get(route('dashboard'))->assertRedirect(route('user-lock.show'));
});

it('keeps the browser locked after a wrong password, and says so on the page', function (): void {
    $this->actingAs($this->user)->post(route('user-lock.store'));
    $wrong = TestCredentials::password('wrong');
    expect($wrong)->not->toBe(TestCredentials::password());

    $this->actingAs($this->user)->from(route('user-lock.show'))
        ->post(route('user-lock.unlock'), ['password' => $wrong])
        ->assertRedirect(route('user-lock.show'))
        ->assertSessionHasErrors('password');

    $this->actingAs($this->user)->get(route('dashboard'))->assertRedirect(route('user-lock.show'));
});

it('unlocks with a code emailed to the account\'s own address', function (): void {
    $this->actingAs($this->user)->post(route('user-lock.store'));

    $this->actingAs($this->user)->get(route('user-lock.show'))->assertDontSee('name="code"', escape: false);

    $this->actingAs($this->user)->from(route('user-lock.show'))
        ->post(route('user-lock.code'))
        ->assertRedirect(route('user-lock.show'))
        ->assertSessionHas('status', 'confirm-code-sent');

    Notification::assertSentOnDemand(OneTimeCode::class, fn (OneTimeCode $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === $this->user->email);

    $this->actingAs($this->user)->get(route('user-lock.show'))
        ->assertSee('name="code"', escape: false)
        ->assertSee(route('user-lock.code.unlock'), escape: false);

    $this->actingAs($this->user)->post(route('user-lock.code.unlock'), ['code' => sentUnlockCode()])
        ->assertRedirect(AuthPreset::afterLoginRedirect())
        ->assertSessionHasNoErrors();

    $this->actingAs($this->user)->get(route('dashboard'))->assertOk();
});

it('refuses a wrong code and stays locked', function (): void {
    $this->actingAs($this->user)->post(route('user-lock.store'));
    $this->actingAs($this->user)->post(route('user-lock.code'));
    $wrong = sentUnlockCode() === '000000' ? '111111' : '000000';

    $this->actingAs($this->user)->from(route('user-lock.show'))
        ->post(route('user-lock.code.unlock'), ['code' => $wrong])
        ->assertRedirect(route('user-lock.show'))
        ->assertSessionHasErrors('code');

    $this->actingAs($this->user)->get(route('dashboard'))->assertRedirect(route('user-lock.show'));
});

it('signs out a browser whose lifetime has ended, and says why on the sign-in page', function (): void {
    config(['laranail.authkit.sessions.absolute_lifetime_minutes' => 60]);

    $this->actingAs($this->user)->get(route('dashboard'))->assertOk();

    $this->travel(61)->minutes();
    $this->actingAs($this->user)->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();

    $this->get(route('login'))->assertOk()->assertSee(__('laranail/authkit::messages.session_expired'));
});

it('answers a locked request that expects JSON with AuthKit\'s 423', function (): void {
    $this->actingAs($this->user)->post(route('user-lock.store'));

    $this->actingAs($this->user)->getJson(route('dashboard'))
        ->assertStatus(423)
        ->assertJsonPath('data.reason', 'session_locked');
});

it('leaves the lock page for an unlocked browser, and lets a locked one sign out', function (): void {
    $this->actingAs($this->user)->get(route('user-lock.show'))->assertRedirect(AuthPreset::afterLoginRedirect());

    $this->actingAs($this->user)->post(route('user-lock.store'));
    $this->actingAs($this->user)->post(route('logout'))->assertRedirect();
    $this->assertGuest();
});

it('offers the lock in the menu', function (): void {
    $this->actingAs($this->user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('user-lock.store'), escape: false);
});

it('puts every signed-in page behind the lock, except those a locked browser needs', function (): void {
    // Each exemption is a page a locked browser must still reach. A stale entry fails below, so the
    // list cannot quietly cover a page added later.
    $exempt = [
        'user-lock.show', 'user-lock.store', 'user-lock.unlock', 'user-lock.code', 'user-lock.code.unlock',
        'logout',
        'password.confirm', 'password.confirm.store', 'password.confirm.code', 'password.confirm.code.store', 'password.confirmation',
        'passkey.confirm-options', 'passkey.confirm',
        'verification.notice', 'verification.verify', 'verification.send',
    ];
    $prefix = AuthPreset::routeNamePrefix();
    $checked = [];
    $seenExempt = [];

    foreach (Route::getRoutes() as $route) {
        $name = (string) $route->getName();
        $middleware = $route->gatherMiddleware();

        if (! str_starts_with($name, $prefix) || ! in_array('auth:' . AuthPreset::guard(), $middleware, true)) {
            continue;
        }

        $bare = substr($name, strlen($prefix));

        if (in_array($bare, $exempt, true)) {
            $seenExempt[] = $bare;

            continue;
        }

        expect(in_array(RequireUnlockedSession::class, $middleware, true))->toBeTrue("{$name} is not behind the session lock");
        $checked[] = $bare;
    }

    expect($checked)->toContain('dashboard', 'user-password.edit', 'user-sessions.index', 'user-passkeys.index')
        ->and(count($checked))->toBeGreaterThanOrEqual(15)
        ->and(array_values(array_diff($exempt, $seenExempt)))->toBe([]);
});
