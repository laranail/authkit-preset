<?php

declare(strict_types=1);

/**
 * The login page's register link and the register page's form follow AuthKit's
 * `RegistrationPolicyInterface`, not only Fortify's feature list: with registration closed the
 * link would lead to a form whose every submission is refused.
 */
it('links to registration while it is open', function (): void {
    $this->get(route('login'))->assertOk()->assertSee(route('register'), escape: false);
    $this->get(route('register'))->assertOk()->assertSee('name="password"', escape: false);
});

it('hides the link and the form once registration is closed', function (): void {
    config(['laranail.authkit.registration.enabled' => false]);

    $this->get(route('login'))->assertOk()
        ->assertDontSee('href="' . route('register') . '"', escape: false);

    $this->get(route('register'))->assertOk()
        ->assertDontSee('name="password"', escape: false)
        ->assertSee('Registration is closed.');
});

it('keeps the link when only provider sign-up is closed', function (): void {
    config(['laranail.authkit.registration.providers' => false]);

    $this->get(route('login'))->assertOk()->assertSee(route('register'), escape: false);
});
