<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\TreatsPasswordsAsGenerated;
use Simtabi\Laranail\AuthKit\Notifications\OneTimeCode;

/**
 * The confirm-password page offers an emailed code beside the password, through AuthKit's
 * `PasswordConfirmationsInterface::confirmWithCode()`, for an account that has no password of its
 * own (one a provider created) or a holder without it to hand.
 */
function sentConfirmationCode(): string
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

    $this->user = User::factory()->create();
});

it('offers an emailed code beside the password', function (): void {
    $this->actingAs($this->user)->get(route('password.confirm'))
        ->assertOk()
        ->assertSee(route('password.confirm.code'), escape: false)
        ->assertDontSee('name="code"', escape: false);
});

it('emails a code to the account\'s own address and confirms with it', function (): void {
    $this->actingAs($this->user)->from(route('password.confirm'))
        ->post(route('password.confirm.code'))
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHas('status', 'confirm-code-sent');

    Notification::assertSentOnDemand(OneTimeCode::class, fn (OneTimeCode $notification, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === $this->user->email);

    $this->actingAs($this->user)->get(route('password.confirm'))
        ->assertSee('name="code"', escape: false)
        ->assertSee(route('password.confirm.code.store'), escape: false);

    $this->actingAs($this->user)
        ->post(route('password.confirm.code.store'), ['code' => sentConfirmationCode()])
        ->assertRedirect()
        ->assertSessionHasNoErrors()
        ->assertSessionHas('auth.password_confirmed_at');
});

it('refuses a wrong code and records no confirmation', function (): void {
    $this->actingAs($this->user)->post(route('password.confirm.code'));
    $wrong = sentConfirmationCode() === '000000' ? '111111' : '000000';

    $this->actingAs($this->user)->from(route('password.confirm'))
        ->post(route('password.confirm.code.store'), ['code' => $wrong])
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHasErrors('code')
        ->assertSessionMissing('auth.password_confirmed_at');
});

it('answers a second send inside the cooldown on the page, not with an error page', function (): void {
    $this->actingAs($this->user)->post(route('password.confirm.code'));

    $this->actingAs($this->user)->from(route('password.confirm'))
        ->post(route('password.confirm.code'))
        ->assertRedirect(route('password.confirm'))
        ->assertSessionHasErrors('code');

    Notification::assertSentOnDemandTimes(OneTimeCode::class, 1);
});

it('sends nothing to a guest', function (): void {
    $this->post(route('password.confirm.code'))->assertRedirect();
    $this->post(route('password.confirm.code.store'), ['code' => '123456'])->assertRedirect();

    Notification::assertNothingSent();
});
