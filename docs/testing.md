# Testing

From the package directory, run:

```bash
XDEBUG_MODE=off vendor/bin/pest --colors=never --no-coverage
composer pint
```

The package tests cover installation, route registration, resource publishing, bot protection, passkey controllers, API tokens, and profile/password updates. Published-form integration tests read the rendered actions and inputs, then submit them to real core registration, password reset, profile and verified email-change handlers; published login and recovery-code tests also exercise the backend. Documentation changes do not require these commands, but application changes to the selected flows should be tested against the installed route surface.

At minimum, cover each enabled web feature for its guest/authenticated middleware, expected redirect or validation error, and feature-disabled absence. Cover CAPTCHA success and failure for every published guest form; route throttling and Auth Kit credential throttling separately; and mail/signed-link behavior for password reset and verification. For API installations, cover token issuance, bearer-token access, invalid credentials, `429` responses, current-token logout, and that disabled feature endpoints return no route.

Test published route/view changes using their configured prefixes and guard. When the optional social package is installed, exercise its callback URLs with a provider test application. Test passkeys on the actual HTTPS host and relying-party ID planned for deployment. Test the production host/origin configuration before releasing passkeys or OAuth.

## Check your application's sign-in

The package publishes an acceptance suite that runs in your application, against your own routes,
rendered pages, user model and configuration:

```bash
php artisan vendor:publish --tag=laranail::authkit-preset-tests
php artisan test tests/Feature/AuthKit
```

It lands at `tests/Feature/AuthKit/AuthKitAcceptanceTest.php`, a PHPUnit class extending your
`Tests\TestCase`, so it runs under PHPUnit and Pest alike. Each check reads the form off the page
and submits what the page asks for:

- a user signs in through the form and signs out with a POST;
- a wrong password signs nobody in;
- signing out by GET is refused with `405`, so no link or image can sign a user out;
- a reset link reaches a known address, and an unknown address gets the same answer, so the form
  does not tell anyone which addresses hold an account;
- a new account registers through the form, filling the name and confirmation fields only when the
  page shows them;
- with two-factor authentication on, a password alone does not sign in an enrolled user, and a
  recovery code then completes the challenge.

A flow your application has switched off is skipped, not failed. It uses your user model's factory
and generates every password at run time. The breached-password lookup is faked, so it makes no
network call. With a CAPTCHA switched on, fake it in your test environment first. The file is yours
to edit; publishing again with `--force` replaces it.

The package runs the same file against its workbench on every test run, once as published and once
with two-factor authentication on, so what is published is what is tested.

## CI and local databases

Local tests use SQLite. GitHub Actions runs the suite on PHP 8.5 with both the lowest and the
newest dependencies Composer allows, and also checks MySQL, MariaDB and PostgreSQL on PHP 8.5.
A PHP 8.6 nightly leg runs for information only: its failures do not fail the workflow. Coverage
is disabled and server-database suites run sequentially. No local database server installation is
required. `composer test` runs the suite serially, as CI does. Do not add `--parallel`: several
tests publish views and routes into the shared testbench skeleton, and measured 2026-12-10, 11 of
176 fail when run in parallel and all pass serially.

## Package guard coverage

The normal sequential command collects `tests/Architecture` as well as feature tests:

- `AssertsNoFacadeCalls` scans all package classes with a file-count floor. Providers are the
  composition root. Retained static/framework bridges have a reason beside the exact call;
  there is no whole-file allowlist. New hidden service dependencies fail the scan.
- `AssertsDriverContract` rejects bare package config reads in source and routes. Driver tests
  resolve the actual configured guards, issuers, providers or frontend stacks; these checks do
  not replace a manager with a mock.
- Published-config tests use application files and the package's actual load path, not a config
  value planted by the harness. Core, preset and OAuth use Laravel's config bootstrap; social
  exercises the package-tools published override bridge.
- `AssertsNoStateLeak` runs two distinct request identities/mounts in one container, retaining
  singletons and statics while flushing scoped instances. The first marker must be observed and
  cannot leak into the second request.
- The credential guard still scans the full test tree, with runtime-generated secrets.

For a focused run:

```bash
XDEBUG_MODE=off vendor/bin/pest --colors=never --no-coverage tests/Architecture tests/Feature/DriverContractTest.php tests/Feature/RequestStateIsolationTest.php tests/Feature/PublishedConfigOverrideTest.php
```

Resolve actions, controllers and rules through Laravel's container so their constructor contracts
are supplied. Manual construction and subclasses with their own constructors must supply or
forward those dependencies. Public execution methods and static compatibility APIs keep their
existing signatures.

---

[← Docs index](../README.md#documentation)
