# Changelog

All notable changes to `laranail/authkit-preset` are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Added

- An opt-in account area, `AuthPreset::account()->register()`, per guard: Profile, Email, Password,
  Security and Data pages under one navigation, at `/account` or on the guard's own host. The pages
  need a verified email address, and sensitive ones a fresh password confirmation. The older
  `/user/*` pages keep working. See [docs/account-area.md](docs/account-area.md).
- Name columns can be `name` or `first_name` and `last_name`, and a username page appears when
  AuthKit signs people in with a username. `laranail/username` rules apply when it is installed.
- A `profile_update` throttle, and `routes/web-account.php` in the published route files.
- A security questions page in the account area, when AuthKit has them on. It needs the first
  AuthKit release after 0.7.0-rc.5.

### Changed

- With the account area on, the email-change and two-factor steps that used to redirect to the
  `/user/*` pages redirect to the account area instead.

### Security

- The emailed code on the confirm-password and locked-session pages is accepted only from a
  passwordless account, enforced by AuthKit 0.7.0-rc.6, which this now requires; any other account is
  told on the page to use its password. AuthKit's
  `laranail.authkit.password_confirmation.restrict_email_code` set to `false` restores the old rule.

## [0.8.0] - 2027-01-05

### Security

- Two mounts on the same host and prefix are now refused even when no mount has a host. Before, the
  later one silently took the other's sign-in pages.
- A password confirmation recorded outside the mounts no longer counts on an additional guard's
  pages, which ask for it again.
- A guard registered from `boot()` is refused. It was defined with no pages, without a word.
- `GuardBuilder::middleware()` refuses `auth`, `verified` and `password.confirm`, which put the
  sign-in pages behind sign-in. Use `requireVerifiedEmail()` for verification.
- Password reset on an additional mount used the primary population's broker, so it mailed and reset
  the customer account that shared the address. It now uses the mount's own.
- A signed-out visitor of an additional mount's page was sent to the primary mount's sign-in form,
  and a signed-in one on its guest pages to the primary dashboard. Both now stay on the mount.
- Reset and verification mails asked for on an additional mount linked to the primary mount.
- An additional mount without its own domain sent its users to the primary dashboard after sign-in
  (by password or passkey) and registration. It now uses its own dashboard and login page.
- A two-factor sign-in started on one guard could be finished on another mount's challenge page.
  It now returns to that mount's sign-in page.
- Accounts with the same id on two guards shared the request limits on an additional mount's pages.
  The primary mount's limits are unchanged.
- An additional mount offers no password reset while its broker writes to the same token table as
  another population's. Tokens are keyed by the email address alone, so give the broker its own
  `table`. See `docs/password-reset.md`.
- With mount domains, an additional mount's host served the primary guard's REST API. It now
  answers 404 there.

Published route files are copies: republish `web.php` and `web-mount.php` to get these.
- A wrong current password on the change-password page counts once toward account lockout. AuthKit
  0.7 counts it itself, and the preset counted it a second time.
- A disabled account can no longer sign in with a passkey. The preset's passkey sign-in logged the
  guard in itself, skipping AuthKit's account status check; it now goes through
  `LoginUserInterface`, which also dispatches `SessionAuthenticated`.
- A session signed in before its account was disabled no longer reaches the preset's pages. Every
  signed-in route except sign-out and the session lock now carries AuthKit's
  `laranail-authkit-active` middleware, which answers `403`. Nothing changes unless an account
  status is configured. Published route files keep their old middleware until republished.
- A session that reaches AuthKit's absolute lifetime on an additional guard mount now signs that
  guard out. AuthKit signs out only `laranail.authkit.guard`, so the mount's remember-me cookie
  survived and signed the browser straight back in.
- **Breaking:** with no built assets, the layout loads Tailwind's browser build from
  `cdn.jsdelivr.net` only in the `local` and `testing` environments. It used to load it everywhere,
  running a third-party script on the password pages in production. Build your assets
  (`npm run build`), or set `AUTHKIT_PRESET_TAILWIND_CDN=true` to keep the old behaviour. Published
  layout views keep the old line until republished.
- **Breaking:** an additional guard mount no longer registers anyone unless it opts in with
  `'registration' => true`. Every mount used to offer public sign-up while registration was on, so
  anyone could create an account on an `admin` mount. A mount that has not opted in has no register
  routes, and the registration policy refuses accounts created on its URLs, a first provider
  sign-in through authkit-social-login included. The primary mount is unchanged.

### Changed

- **Breaking:** `laranail/authkit` 0.7 (0.7.0-rc.2 or later) and `laranail/captcha` 0.3 are required, for their security
  fixes.
- **Breaking:** `laranail/otp` 0.4 or later is required. The code field passes `size` to the OTP
  input, which 0.3 ignores.

### Upgrading

- **Additional guard mounts:** add `'registration' => true` to each entry of
  `laranail.authkit-preset.guards` that must keep public sign-up:
  `'partner' => ['prefix' => 'partner/auth', 'name' => 'partner.', 'registration' => true]`.
  Leave it off staff and admin mounts, and review the accounts already registered on them.
- **Republish published route files and views**
  (`php artisan vendor:publish --tag=laranail::authkit-preset-routes --force`, and the same with
  `laranail::authkit-preset-views`, after saving your changes). An old route copy still mounts the
  register routes, which now answer `404` for the form and create no account on submit. A login
  view published before 0.3.0 links to a route that no longer exists and fails on such a mount.

### Added

- Web pages for sign-in with an emailed or texted code, when AuthKit's passwordless sign-in is on. A
  second factor is still asked for.
- The application's sign-up questions on the register page, a form for each onboarding step, and,
  with the `account-lifecycle` feature, a page to download account data or close the account.

- Optional forms without a page load (`->ajax()` or `AUTHKIT_PRESET_AJAX`): fetch submission with
  inline errors and toasts, on the same routes and checks. Off by default.
- `GuardBuilder::requireVerifiedEmail()`.
- `design()`, on a mount and on `PresetSetup`: take pages from a view namespace.
- `captcha()`, `throttle()`, `branding()` and `template()` on a guard's mount.
- `login`, `register`, `password_email`, `password_reset`, `passkey`, `verification` and
  `email_change` under `throttles`, in place of fixed `throttle:` figures. Each endpoint now has its
  own counter: sign-in, registration and password reset no longer share one.
- AuthKit's `requireTwoFactor()`, application-wide or on one guard, now covers the browser pages:
  an account without a factor is sent to enrol, and a session that never answered its factor is
  signed out. The `laranail-authkit-preset-two-factor` middleware does the same on your own pages.
- `prefix()` nests a guard's pages under its name when they would take the primary guard's, and
  `underGuard:` forces or forbids that.
- Needs `laranail/authkit` `^0.7.0-rc.4`, for `registerGuard()` and `gates()`.
- Guard examples in `docs/recipes/guard-examples.md`, with a test.
- The devices page signs out all other browsers, or everywhere including this one.
- `preset()` on AuthKit's fluent chain: features, paths, branding, redirects, code fields, throttles
  and per-page templates from a service provider.
- `views`: render one page from the application's own view.
- `mount()` inside AuthKit's `registersImplementation()` mounts a guard's pages. Needs
  `laranail/authkit` `^0.7.0-rc.3`.
- A worked SaaS example (customers and staff roles) in `docs/guards.md`, with a test.
- A mount can have its own host: `laranail.authkit-preset.domain` (`AUTHKIT_PRESET_DOMAIN`) for the
  primary one, `domain` on each entry under `guards`. See `docs/route-configuration.md`.
- A `passwords` option on an additional mount names its password broker.
- The installer writes safer session defaults where unset: a 60 minute idle and 24 hour overall
  timeout, 30 day "remember me" and a `__Host-` session cookie name. The new cookie name signs
  signed-in users out once. See `docs/environment.md`.
- An interactive install offers to replace Laravel's own `SESSION_LIFETIME=120` with 60.
- `AuthPreset::addGuard()` declares a second kind of user with its own provider, reset table, mount
  and session cookie. See `docs/guards.md`.
- Mount options `middleware` and `session_paths`.
- Optional impersonation across guards through `laranail/impersonator`: nobody may until the app
  defines the `impersonate` gate, and account changes are refused while it lasts.

## [0.7.0] - 2026-12-30

### Security

- The passkey browser client follows only same-origin redirects, so an off-origin or `javascript:`
  target reloads the page instead (#90).
- `--email-verification` now adds `MustVerifyEmail` to the authentication model. Without it Laravel's
  `verified` middleware admitted unverified users (#91).
- Additional guard mounts use their own guard for password confirmation, logout, registration and
  passkeys (#92). A password confirmation made for one guard or account no longer satisfies another
  mount, and `password.confirm` on an additional mount redirects to that mount's page. A passkey is
  accepted only when the mount guard's provider loads its owner.
- Password confirmation, password update and two-factor routes have their own per-account and per-IP
  limiters, and wrong passwords and codes count toward account lockout (#93).
- The profile and email-change routes require `password.confirm`
  ([authkit#148](https://github.com/laranail/authkit/issues/148)).

### Changed

- **Breaking:** `laranail/authkit` is required at `^0.6` (was `^0.5.1`). The README's repositories
  block now lists `laranail/otp`, which AuthKit and this package both require.
- **Breaking:** `laranail/captcha` is required at `^0.2` (was `^0.1`), so every `APP_ENV` except `local`
  and `testing` counts as production: test keys and the null provider are refused there. See
  [captcha's upgrade guide](https://github.com/laranail/captcha/blob/main/UPGRADING.md).
- The profile page now asks for a password confirmation first, including when someone follows an
  email-change link.
- A locked account can no longer confirm or change its password, or use a two-factor code, until the
  lock ends or the password is reset.
- The two-factor routes use named limiters (`laranail-authkit-preset-*`), with budgets under
  `laranail.authkit-preset.throttles`.
- Re-running the installer warns when `resources/js/passkeys.js` differs from the shipped file, and
  `--force` backs it up and replaces it (#94).

### Upgrading

- Read AuthKit's upgrading guide for 0.6 first. API tokens are now held to their abilities, so an
  API client needs `user:read`, `user:update-profile` or `user:update-password` for the routes it
  calls, and tokens issued under other ability names must be reissued. Run `php artisan migrate`.
- Run the installer with `--passkeys --force` (or copy the file) to update the passkey client, then
  rebuild assets.
- Republish any published route files and views; the copies keep the old behaviour.

## [0.6.0] - 2026-12-17

### Added

- Reusable modal components: `modal` (a native `<dialog>`), `steps` and `step`, `secret-key` with a copy button, `alert` and `two-factor-setup`, which renders the whole authenticator modal (QR code, numbered steps, secret key, six-box code field, Cancel and Activate). The setup page now delegates to it. `code-input` gained a `variant` prop that overrides the configured look for one field.

### Changed

- `laranail/otp` may now be `^0.3 || ^0.4`. The setup modal asks for large boxes (`size="lg"`), which otp 0.4 draws and 0.3 ignores. `laranail/authkit` still allows otp `^0.2 || ^0.3`, so an install resolves 0.3 until authkit widens it.

## [0.5.0] - 2026-12-17

### Changed -- code fields use `laranail/otp`

- The pages that ask for a six-digit code (the emailed code on the confirm-password and locked-session
  pages, and authenticator setup) render the new `<x-laranail-authkit-preset::code-input>`, which wraps
  `laranail/otp`'s `field` component in place of a hand-written field. The default look is grouped (`123 456`); `laranail.authkit-preset.code_input.variant`
  (`AUTHKIT_PRESET_CODE_INPUT`) picks `segmented`, `single` or `masked` instead, and an unknown name
  throws. Every variant is a real `<input name="code">`, so forms submit without JavaScript. The sign-in
  challenge keeps its plain field, because it also takes a recovery code of up to 21 characters.
- `laranail.authkit-preset.code_input.engine` (`AUTHKIT_PRESET_CODE_ENGINE`, default `vanilla`) picks otp's
  own script or its Alpine plugin (`alpine`); an unknown name throws. The application registers the plugin
  itself, as it owns Alpine.
- The layout links otp's stylesheet and script through `<x-laranail-otp::styles />` and
  `<x-laranail-otp::scripts />`, which render nothing until the assets are published, and the installer
  publishes them (`laranail::otp-assets`). An application that published the views keeps its own markup until it
  republishes them.
- `laranail/otp ^0.3` is a direct requirement, because the views use its components, and `laranail/authkit` is now `^0.5.1`, the first release that allows otp 0.3.

## [0.4.0] - 2026-12-16

### Changed -- requires `laranail/authkit ^0.5`

- authkit 0.4.0 merged its lockout, passkey, suspicious-login, one-time-code and session tables into one
  migration, `create_authkit_tables`. The installer still looked for `create_authkit_account_lockouts_table`, which
  no longer exists, so a second run republished the file instead of reporting "Skipped", and it published the same
  file again for passkeys under a name that also never matched. It now publishes `laranail::authkit-table-migrations`
  once and checks for `create_authkit_tables`; the separate passkeys publish is gone because that file already
  creates the table. The `passkey_migration` message stays in `lang/en/installer.php`.
- `laranail/authkit` is required at `^0.5@rc`, which brings `laranail/otp`; the repositories block lists it, since
  Composer ignores a dependency's own `repositories`.
- `extra.branch-alias` is `0.4.x-dev`.

## [0.3.2] - 2026-12-15

### Changed -- `laravel/framework` floor raised to 13.46

- `laravel/framework` now requires `^13.46`. Releases from 13.0.0 to 13.45.x are named by security
  advisories published on 2026-11-17, 2026-11-24, 2026-12-02 and 2026-12-09, and Composer's security
  blocking refuses them, so no installation could resolve to them anyway; the constraint now says so.

## [0.3.1] - 2026-12-10

### Added -- a lock page, and signing out one device

- A lock page for AuthKit's session lock. A browser AuthKit has locked, idle past
  `AUTHKIT_SESSIONS_IDLE_LOCK_MINUTES` or locked from the new **Lock** menu item, goes there and
  comes back to the page it asked for once the password unlocks it. An account with no password of
  its own unlocks with an emailed code. A wrong password counts toward sign-in lockout and a wrong
  code against the code budget, as on AuthKit's API.
- A devices page (`user-sessions.index`): the browsers signed in to the account, with a **Sign out**
  button for each and checkboxes to sign out several at once. It is behind a fresh password
  confirmation, names each browser by an opaque handle rather than its session id, never offers
  this browser, and cycles the remember-me token so a signed-out browser cannot sign straight back
  in. It needs the `database` session driver and says so otherwise. See [sessions](docs/sessions.md).

### Changed -- the account pages follow AuthKit's lock and lifetime

- The dashboard, password, profile, passkey and two-factor pages now ask AuthKit whether the browser
  is locked or ended (`RequireUnlockedSession`). Until now only AuthKit's API did, so an idle lock or
  absolute lifetime set in AuthKit never reached a browser. Both settings are off by default, so an
  application that set neither sees no change. A published route file keeps its old copy until it
  is published again.
- The sign-in page shows a status message, such as why a session ended.

## [0.3.0] - 2026-12-10

### Added -- an acceptance suite for your application

- `php artisan vendor:publish --tag=laranail::authkit-preset-tests` publishes
  `tests/Feature/AuthKit/AuthKitAcceptanceTest.php`, which drives the application's own sign-in,
  sign-out, reset, registration and two-factor pages through their rendered forms. It checks that
  sign-out refuses GET, that the reset form answers an unknown address as it answers a known one, and
  that a password alone does not pass an enrolled second factor. Switched-off flows are skipped. The
  package runs the same file against its workbench, with and without two-factor authentication.

### Added -- the password rules, the fields AuthKit asks for, and branding

- The registration, reset and change-password forms show the password rules under the field, read
  from AuthKit's `passwordRequirements()`, so they follow its policy settings. Most first
  submissions failed without them: the minimum is 15 characters.
- The registration form labels the name optional and drops the confirmation field when AuthKit's
  `registration.require_name` and `registration.confirm_password` say so.
- `branding` (`AUTHKIT_PRESET_BRAND_*`): the product's name, logo, favicon and primary colour on
  every auth page, as data the layout reads. A value that is not an `https://` URL, a site path or
  a hex colour is ignored, never printed. See [customization](docs/customization.md#branding).
- These need the AuthKit release after 0.2.2, which adds `passwordRequirements()` and the
  registration settings. The `laranail/authkit` constraint is raised to that release when it is
  tagged; until then this branch is tested against AuthKit's development branch.

### Added -- confirm with an emailed code, and a closed registration

- The confirm-password page offers an emailed code beside the password, for an account with no
  password of its own: `POST /auth/user/confirm-password/code` sends it and
  `POST /auth/user/confirm-password/code/verify` checks it, through AuthKit's
  `PasswordConfirmationsInterface::confirmWithCode()`. See
  [password updates](docs/password-updates.md#confirming-the-password).
- The login page's register link and the register page's form follow AuthKit's
  `RegistrationPolicyInterface`: with registration closed the link goes and the page says so.

### Changed -- the challenge signs in through AuthKit

- Finishing the two-factor challenge signs in through AuthKit's `LoginUserInterface`, as every
  other sign-in does, rather than calling the guard directly. A disabled account (AuthKit's
  `AccountStatusInterface`) is refused there with `403`, and listeners hear AuthKit's
  `SessionAuthenticated`. The pending sign-in is spent first, so a refusal cannot be retried with
  the same code.
- The pending sign-in is read and written under `AuthKit::TWO_FACTOR_PENDING`, the key
  authkit-social-login uses, instead of a literal copy of it.
- `laranail/authkit` is required at `^0.3`. The constant first shipped in 0.2.2; 0.3 adds the
  registration policy and the emailed-code confirmation the pages above use.

## [0.2.0] - 2026-12-10

### Changed -- requires laranail/console 0.1.9

- `laranail/console` is now `^0.1.9`, the first release whose `Prompter` docblocks list
  multiselect's `info` parameter. The installer passes it, so its scoped
  `@phpstan-ignore argument.unknown` is gone; under console 0.1.8 static analysis rejects the call.

### Changed -- BREAKING: requires AuthKit 0.2

- `laranail/authkit` is required at `^0.2`, the first release with `TwoFactorAuthenticationInterface` and
  the decorator seams the browser flows now resolve. It replaces `^0.1.3 || dev-main`: `dev-main` was
  there until a stable tag carried the email-change backend, which v0.1.3 did, and `dev-main` still
  satisfies `^0.2` through its `0.2.x-dev` alias.

### Changed -- the browser flows go through an application's AuthKit decorators

- The login, two-factor, profile and email-change controllers ask for AuthKit's
  `TwoFactorAuthenticationInterface` and `EmailChangeInterface` instead of the classes, so a
  decorator an application registers with `$app->extend()` sees these flows too.
  `tests/Architecture/AuthKitSeamsTest.php` fails on any controller that types an AuthKit service
  class. This needs the AuthKit release that adds those interfaces; the `laranail/authkit`
  constraint is raised to it when that release is tagged.

### Added

- **The installer publishes AuthKit's account lockout migration on every install**, whichever
  features are chosen. AuthKit turns account lockout on by default and fails sign-in closed without
  its table. It is published once: a re-run skips it, as it does the other migrations. An AuthKit
  that hands the migrator its own migrations creates the table from `php artisan migrate` anyway;
  the published copy keeps the shipped file name, so the two never both run.
- **Tests no longer add `two_factor_method` when AuthKit's schema already has it**, so the suite
  passes against an AuthKit whose migrations create the column as well as one whose do not.

- **Larastan at level 8** (`composer analyse`, `static-analysis.yml`), matching laranail/authkit.
  `phpstan-baseline.neon` holds 6 entries, each named in `BaselineAdmissibilityTest`, which refuses
  any finding that means the code cannot work as written; CI fails if the baseline grows past 6.
- **Controllers that read the signed-in user now say it cannot be null.** A route mounted without
  authentication middleware fails with a `LogicException` naming the route, rather than a
  `TypeError` or a null-property warning inside AuthKit's services.
- **A documentation guard** (`tests/Architecture/DocumentationStandardTest.php`): 26 pages, each
  ending at the index footer once, linked from the README, with one H1; every env name the config
  reads is documented and every documented `AUTHKIT_PRESET_*` name is read; every `--tag=` in the
  docs is registered and every registered tag is documented.
- Verified email-change browser confirmation, pending status, expiry, resend and cancellation, using AuthKit's backend with guard-aware links and translated feedback.
- Integration tests for published views/routes and real authentication flows, including recovery codes, disabled features and multiple guards.
- Browser two-factor challenge started, failed and completed events, with immutable account/guard metadata and no duplicate core account hooks.
- Collect architecture tests in the default PHPUnit suite and require package-tools `^0.1.13` for shared guards.
- Installer `--dry-run` previews selected actions without file changes, and repeatable `--skip`
  leaves selected steps untouched. Unknown step names fail before any writes; `--force` remains supported.
- **`<x-laranail-authkit-preset::social-buttons />`**, the social-buttons wrapper under the package's
  own component prefix. Blade class aliases are a flat registry, so the bare name it shipped under
  could be claimed by any sibling package or the application. The login and registration views use
  the new tag. Guarded against Blade's live registries with package-tools' `AssertsRegisteredNames`.
- **A Pint gate in CI** (`code-style.yml`, running `composer pint`), so formatting is checked on every
  pull request rather than drifting on `main`.
- **Opt-in TOTP account security pages and routes**, including enrollment, login challenge, disable, and recovery-code flows, with installer support for publishing the migration and enabling the feature.
- **Consistent inline form errors and input styling** across authentication, passkey, and two-factor forms. Social login buttons appear only when the social package is installed.
- **The social package's buttons on the login and registration pages**, when
  `laranail/authkit-social-login` is installed. The preset no longer ships a buttons component,
  provider icons, or a social-accounts view.
- **`assertNoNullOnlyOptionGuards()` is enforced over `src/`**, so the shape cannot return.
- **Social buttons are configuration, not Blade.** `AuthPreset::socialProviders()` returns
  render-ready descriptors and the component loops over them, so adding or restyling a provider is a
  `social.ui` entry rather than an edit to `social-buttons.blade.php`. Icons moved to individual
  views under `icons/`, which an application can override one at a time.
  This also fixes a real gap: the previous resolver validated a slug against the `SocialProvider`
  enum, so a provider contributed through the identity-provider registry was filtered out and could
  never render however correctly it had been registered.
  `enabledSocialProviders()` keeps returning slugs and is unchanged for published views.
- **Apple sign-in support.** An Apple button in the social-buttons component, `apple` accepted by
  `--social=`, and — the part that is not cosmetic — the `social.callback` route now accepts **POST**
  as well as GET and is excluded from CSRF.
  Apple requests the `name` and `email` scopes, which forces `response_mode=form_post`, so Apple POSTs
  the callback from its own servers with no session and no CSRF token. The previous GET-only route
  answered 405. The exclusion names `PreventRequestForgery` because that is what Laravel's `web` group
  actually registers; `VerifyCsrfToken` and `ValidateCsrfToken` are deprecated subclasses and
  excluding either would silently do nothing.
- A `NamingConventionTest` that asserts the public names against the **live registries** on a booted
  application, rather than the provider source, so the guard survives a refactor.
- A translation namespace. The package previously shipped none, so every user-facing string was
  hardcoded English with no override point. 67 keys now live under
  `laranail/authkit-preset::messages`, publishable to `lang/vendor/laranail-authkit-preset`.
- **Test credentials are generated at run time.** Passwords, secrets and tokens in the tests and the
  workbench factory come from package-tools' `TestCredentials`, so no literal reaches the repository
  for a secret scanner to report. `tests/Architecture/NoLiteralCredentialsTest.php` fails the suite
  on any literal left behind. The `laranail/package-tools` floor is now `^0.1.10`, the first release
  that also ships `assertCredentialPurposesAreWordsIn()`: a second test keeps every
  `TestCredentials` purpose a single plain lowercase word, since a secret scanner reads a compound
  purpose as the password.
- **Bare route names resolve through laranail/package-tools' shared `BareRouteNameAliases`**, which
  replaces this package's hand-rolled resolver. Behaviour is unchanged: any bare name maps to the web
  prefix (`laranail-auth.`), then to the API prefix (`laranail-auth-api.`, which also serves the old
  `api.*` names), the resolver installed before it is still chained, a prefix set to `''` installs
  nothing, and no deprecation is raised because the framework reads these names back. The private
  `previousMissingNamedRouteResolver()` now delegates to `BareRouteNameAliases::previousResolver()`,
  which fails loudly if a framework upgrade renames the property it reads. `laranail/package-tools`
  is required at `^0.1.3`, the first release that ships it.
- The package author email is `opensource@simtabi.com`, the family's community address, instead of
  `hello@simtabi.com`.
- Five files reformatted to the shared Pint config; no code changed.
- `laranail::authkit-preset.install` now extends laranail/package-tools' `InstallCommand` and takes
  laranail/console's display API and run lifecycle from its `InteractsWithConsoleServices` and
  `InteractsWithConsoleWriter` traits instead of its `Command` base. Name, options, description,
  listing visibility, output and exit codes are unchanged and pinned by a new contract test. The
  command is bound in the container because the new base takes the `Package` in its constructor,
  and its private `publish()` / `publishMigrations()` helpers are renamed `publishTag()` /
  `publishMigrationOnce()` so they do not collide with the base's public fluent methods.
- **Breaking. The social dependency is now `laranail/authkit-social-login`**, following that
  package's rename. Its repository had been renamed and its manifest had not, so this package
  resolved it through GitHub's rename redirect — correctly, and therefore invisibly.
  Every name derived from that package's slug moves with it. This package no longer reads any of
  them — it delegates social login to that package entirely, below — but an application that
  published the config under the old key still has to rename the file and the key inside it.
  **An application upgrading both packages must re-publish the social config**, or rename its
  published `config/laranail/authkit-social.php` and the key inside it. Nothing errors if it does
  not: the provider lookups simply stop finding a `client_id` and the buttons disappear.
- **The Twitter button is now X**, matching `laranail/authkit-social`'s slug change from `twitter`
  to `x`. Breaking for any application listing `twitter` in
  `laranail.authkit-preset.social.providers`: the button renders nothing and the route returns 404.
- The PHP floor is `^8.4.1`, up from `^8.4`. `laranail/package-tools` and `laranail/console`
  are `^8.4.1`, so a resolver that took the manifest at its word and pinned the platform to
  8.4.0 could not install them. Dependabot does exactly that, and had been failing on it.
- **Breaking.** The view and translation namespaces are now the composer package name,
  `laranail/authkit-preset`, so `view('laranail/authkit-preset::blade.login')` and
  `__('laranail/authkit-preset::messages.login.title')` name the package that ships the file.
  Published files follow into `resources/views/vendor/laranail/authkit-preset` and
  `lang/vendor/laranail/authkit-preset`, which is where Laravel reads them from.
  **Blade component tags keep the hyphen** — `<x-laranail-authkit-preset::layout />` — because
  Blade's tag parser admits no forward slash and would truncate the prefix at `laranail`, rendering
  the tag as literal text with no error. The provider registers that prefix as an alias over the
  same resolved paths, published override directory included, so both spellings find the same file.
- **Breaking.** Renamed from `laranail/auth-preset` to
  `laranail/authkit-preset`, and the namespace moved to `Simtabi\Laranail\AuthKit\Preset\`. The family now shares one root
  namespace with each sibling as a segment under it.
- **Breaking.** Every public name is vendor-scoped. Laravel keeps these in flat global maps, where
  a second package claiming the same key silently replaces the first:
| Surface | Before | After |
|---|---|---|
| Config key | `auth-preset` | `laranail.authkit-preset` |
| Config file | `config/auth-preset.php` | `config/laranail/authkit-preset.php` |
| Publish tags | `auth-preset-config`, … | `laranail::authkit-preset-*` |
| Env prefix | `AUTH_PRESET_*` | `AUTHKIT_PRESET_*` |
| View namespace | `auth-preset` | `laranail-authkit-preset` |
| Blade components | `<x-auth-preset::…>` | `<x-laranail-authkit-preset::…>` |
| Artisan command | `laranail:authkit.install` | `laranail::authkit-preset.install` |
- Release workflow: a `workflow_dispatch` that re-runs a release against a tag that already exists. A release tag can never be moved or reused, so a run that died at `composer install` or in the SBOM step was previously unrecoverable.

### Changed

- **Breaking for PHP 8.4 consumers: the PHP floor is now `^8.5`**, up from `^8.4.1 || ^8.5`. An
  application still on PHP 8.4 can no longer install or update this package; stay on the previous
  release until the host moves to PHP 8.5.
- Require AuthKit `^0.1.3 || dev-main` for the verified email-change backend; Composer uses main until a compatible stable release is tagged.
- Keep profile navigation, form actions and email-change redirects on the current guard's mount.
- Run shared facade/config-key guards and two-request state isolation checks alongside real driver-contract and published-config tests.
- Inject authentication service dependencies; retain documented line-level exceptions for public static compatibility APIs and framework-owned construction.
- Standardized the README, documentation navigation, installation and feature-scope guidance;
  added localization and troubleshooting references and corrected stale setup instructions.
- Aligned contribution guidance and GitHub issue/PR templates with the shared repository conventions.
- CI runs sequential tests on PHP 8.5 against MySQL, MariaDB, and PostgreSQL alongside SQLite.
  Database jobs disable coverage, and the test harness registers migrations consistently across drivers.
- A tag-driven release workflow: it builds the GitHub release body from this file's matching
  section, marks any `-` suffix as a pre-release, and attaches a CycloneDX SBOM. The package had
  none, which is why it has tags and no GitHub releases.
- CI gained a weekly scheduled run on the default branch. Nothing ran on a merge, so drift on
  `main` was invisible until an unrelated pull request went red.
- CI runs sequential tests on PHP 8.5 against MySQL, MariaDB, and PostgreSQL alongside SQLite.
  Database jobs disable coverage, and the test harness registers migrations consistently across drivers.
- Release workflow: `Latest` is no longer asserted for every final tag. A `latest` dispatch input set to `false` lets a patch to an older line publish without demoting a newer one, and the tag shape is validated against the release conventions before anything is published.
- The credential-literal guard's `minFiles` floor now equals the number of files it actually inspects, so a glob that stops matching fails instead of reporting a clean tree.
- Release workflow: `permissions` is read-only at the top level and widened to `contents: write` on the release job only, so a job added later starts with no write access. The tag trigger is one pattern rather than two -- GitHub's `*` matches `.` and `-`, so `v*.*.*` already starts on `v0.1.0-rc.1`.

- `composer test` now runs serially, matching what CI invokes. It ran `pest --parallel`, which
  this suite cannot survive: `UsesPublishedPresetViews` publishes into `resource_path()` and its
  teardown deletes that same shared directory, so one worker's teardown removes another's fixture
  mid-assertion. Measured 2026-11-30 — three parallel runs failed 12, 7 and 7 tests, a different
  set each time, while the serial run passed all 162. CI was never affected because it runs
  `vendor/bin/pest --colors=never`, which is exactly why the local gate was the untrustworthy one.
  The publish site now carries a note against reintroducing `--parallel` before the directory is
  made unique per worker.
### Deprecated

- **`<x-authkit-social-buttons />`.** Use `<x-laranail-authkit-preset::social-buttons />`. The old tag
  still renders the same thing, so a view published before the rename keeps compiling, and raises one
  `E_USER_DEPRECATED` notice per process. It may stop resolving in the next minor after 0.1.

### Removed

- **Social login**, now owned entirely by `laranail/authkit-social-login`. The package moves from
  `require` to `suggest`, and this package registers none of it: the `social` feature and
  `Features::social()`, the `social` config block and `redirects.after_social_login`, the
  `social.redirect` and `social.callback` routes, the authenticated `/user/social-accounts` routes,
  three controllers, `AuthPreset::socialProviders()`, `AuthPreset::enabledSocialProviders()`,
  `AuthPreset::afterSocialLoginRedirect()`, and the `--social` installer option with its provider
  prompt, its migration publish step and its `AUTHKIT_<PROVIDER>_*` writes.
  This package still owns the prefixes, guards, middleware, route-name prefixes and guard mounts;
  the social package inherits them when both are installed.
  **Upgrading:** run `php artisan laranail::authkit-social-login.install --social=<provider>` instead
  of passing `--social` here, and delete the `social` config block. `Features::social()` no longer
  exists, so published config that still references it will fatal.
- **The `COMPOSER_AUTH_TOKEN` secret wiring**, which passed `LARANAIL_REPO_TOKEN` to the shared
  tests workflow for the period when the social dependency was private.
  It was wrong twice over. The dependency is public, so composer clones it anonymously — and
  `LARANAIL_REPO_TOKEN` was never created, so the expression resolved to an empty string and
  configured composer auth with a blank token. That is what produced an install failure naming an
  SSH url this manifest does not contain: composer's GitHubDriver fell back from the API to a direct
  clone and rewrote the url itself, which sent the diagnosis toward credentials for weeks.
- **The Facebook social button and provider key.** `laranail/authkit-social` no longer ships
  `SocialProvider::FACEBOOK` — Facebook asserts no email-verification claim, so it could never sign
  in — and the button, the `--social=` help text, and the documented provider list follow it.
  Breaking for any application listing `facebook` in `laranail.authkit-preset.social.providers`:
  remove it, or the login page renders a button for a provider that returns a 404.
- `composer.lock` is no longer tracked. A library's lock records a resolution consumers never use.

### Fixed

- The installer's feature prompt shows the highlighted feature's description. The descriptions
  were built and then dropped, on a comment saying the prompter could not show them; it forwards
  `info` to Laravel Prompts, which has supported it since 0.3.18.

- **Two-factor pages on a second guard's mount return to that mount.** Enabling, re-submitting
  enrolment or disabling two-factor on, say, `admin/auth` redirected to the primary mount's
  two-factor page, and signing in there sent an enrolled account to the primary mount's challenge
  (the JSON `challenge_url` too). `TwoFactorController` and `LoginController` now name the current
  mount's routes.

- The localization and getting-started pages told readers to publish
  `laranail::authkit-preset-translations`, which was never registered, so the command published
  nothing. The tag is `laranail::authkit-preset-lang`; `architecture.md`'s tag list said the same.
- `testbench.yaml` named a service provider that does not exist (`Simtabi\Laranail\AuthPreset\AuthPresetServiceProvider`)
  since the first commit. Nothing read it until Larastan, which boots the application from it; it now
  lists the providers `tests/TestCase.php` registers, in the same order.
- Publish the full `blade/` and `components/` view tree so application overrides match Laravel's lookup paths; include the companion mount file with published web routes.
- Preserve text input and the full 21-character recovery-code format across factor-proof forms; remove the registration form's fixed password-length hint so it does not contradict configured validation.
- Additional guard routes now resolve the most specific route-name prefix instead of matching the primary guard first.
- Accept full 21-character recovery codes for two-factor challenges, disabling two-factor
  authentication, and regenerating recovery codes.
- Use a text keyboard for the authenticator or recovery-code challenge input.
- `POST {prefix}/user/two-factor` returned a `TypeError` instead of redirecting when two-factor was
  already enabled: `begin()` declared `: View` and returned a `RedirectResponse`.
- The core's Turnstile rule is handed over only while this package is actually protecting the
  forms. It was switched off unconditionally, but `ValidateCaptcha` returns early unless bot
  protection is an enabled feature and that feature is not in the shipped defaults — so an
  application that had enabled Turnstile lost it and got nothing in its place.
- A JSON caller is told a two-factor challenge is required (202) rather than receiving a redirect
  to a browser page. Requires the AuthKit release that stops the core negotiating before it
  authenticates.
- Accept full 21-character recovery codes for two-factor challenges, disabling two-factor
  authentication, and regenerating recovery codes.
- Use a text keyboard for the authenticator or recovery-code challenge input.
- CAPTCHA validation now preserves ordinary field errors for inline display and supports provider-managed fields such as Turnstile.
- Authenticated account pages share the dashboard layout, with account links and a user menu for logout.
- **Bare route names no longer break a sibling package's fallback.** The URL generator holds one
  missing-route resolver and setting it replaces any earlier one, so when this package booted after
  `laranail/error-pages` or `laranail/env-kit-webui` their deprecated bare route names stopped
  resolving. The provider now captures the previously installed resolver and delegates every name it
  does not resolve to it; its own bare names (`login`, `password.reset`, `api.login`, ...) resolve
  exactly as before.
- **`install --stack=` failed instead of prompting.** The fall-through to the interactive stack
  picker was written with `??`, which substitutes for `null` -- what an OMITTED option gives. An
  option supplied without a value arrives as `''`, so the prompt was skipped and the install then
  compared `'' !== 'blade'` and exited with "Only the [blade] stack is currently supported", naming
  a stack the caller never chose. Now uses `strOption()`, which reports absent and empty alike.
- The installer wrote a Tailwind `@source` glob pointing at `vendor/laravel/laranail`, a path that
  never existed. It matched zero files, so a clean asset build purged every utility class the auth
  views use and the pages shipped unstyled.
- `addModelInterface()` returned `implode('', $matches)`, which emits the full match *and* all three
  capture groups — running the installer twice duplicated the class declaration and left the
  application's `User` model a syntax error.
- Migration publishing was not idempotent. `vendor:publish` re-stamps a fresh timestamp on every
  run, so a second install left two files declaring the same table and `migrate` died.
- Release workflow: the CHANGELOG extractor stopped at the next version heading only, so the **last** section in the file ran to EOF and the release body ended in `[0.1.0]: https://...` link-reference lines. It now also stops at the link block.
- `laranail/authkit` is required at `^0.1.2`. `JsonLoginTwoFactorTest` exercises the two-factor
  challenge a JSON caller gets from the browser login, and that branch is only reachable once the
  core authenticates before choosing its response representation, which first ships in authkit
  `v0.1.2`. At `^0.1.1` the `prefer-lowest` legs resolved `v0.1.1` and both tests failed while
  `prefer-stable` passed, so the floor stated less than the code needs.

## [0.1.0] - 2026-10-19

### Added

- The Blade frontend scaffolding for AuthKit: views and routes for login, registration, password
  reset, email verification, two-factor enrolment and challenge, recovery codes, password
  confirmation, profile and password updates, passkeys and a dashboard; multi-guard mounts; the
  `laranail::authkit-preset.install` command; and vendor-scoped names throughout, with the bare
  route names Laravel itself resolves kept working through the URL generator's missing-name hook.

[Unreleased]: https://github.com/laranail/authkit-preset/compare/v0.8.0...HEAD
[0.8.0]: https://github.com/laranail/authkit-preset/compare/v0.7.0...v0.8.0
[0.7.0]: https://github.com/laranail/authkit-preset/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/laranail/authkit-preset/compare/v0.5.0...v0.6.0
[0.5.0]: https://github.com/laranail/authkit-preset/compare/v0.4.0...v0.5.0
[0.4.0]: https://github.com/laranail/authkit-preset/compare/v0.3.2...v0.4.0
[0.2.0]: https://github.com/laranail/authkit-preset/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/laranail/authkit-preset/releases/tag/v0.1.0
