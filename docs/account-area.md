# Account area

One place for a signed-in person to manage their account, off until you ask for it.

```php
use Simtabi\Laranail\AuthKit\Preset\Support\AuthPreset;

// In a service provider's register().
AuthPreset::account()->path('account')->domain(null)->register();
```

The same declaration can go in `config/laranail/authkit-preset.php`:

```php
'account' => [
    'web' => ['path' => 'account', 'domain' => null, 'names' => ['name']],
],
```

## Requirements

Every page needs a signed-in, active account with an unlocked session, its second factor enrolled
where the guard requires one, and a verified email address. Nothing is stored by the browser
(`no-store`). So:

- the email verification feature is on, and
- the guard's model implements `Illuminate\Contracts\Auth\MustVerifyEmail`.

Without either, the application fails as the routes load, and says which.

## Pages

| Path | Page | Shown when | Fresh password confirmation |
| --- | --- | --- | --- |
| `/account` | Redirects to Profile, or Security | always | no |
| `/account/profile` | Name | profile information feature | no |
| `/account/username` | Username | that feature, and AuthKit signs in with a username | yes |
| `/account/email` | Change the address; resend or cancel a pending change | profile information feature | yes |
| `/account/password` | Change the password; asks for the current one | update passwords feature | no |
| `/account/security` | Links to the security pages below | always | no |
| `/account/security/two-factor` | Authenticator setup and recovery codes | two-factor on or required | yes |
| `/account/security/passkeys` | Passkeys | passkeys feature | for changes |
| `/account/security/sessions` | Signed-in devices | always | yes |
| `/account/security/questions` | Security questions | AuthKit has them on | yes |
| `/account/data` | Export your data, close the account | account lifecycle feature | yes |

A feature that is off has no route and no link. The writes are throttled. An impersonated session
cannot change anything here.

The password, two-factor, passkey, session, export and close forms post to the existing `/user/*`
endpoints, which keep their own middleware. All `/user/*` pages keep working. With the account area
on, the email-change and two-factor steps return to it.

Route names are `account-area.*` under the mount's name, such as
`laranail-auth.account-area.profile`.

## Paths and hosts

The default is paths on one host: `example.com/auth` for signing in and `example.com/account` for
the account.

A host of its own is optional, per guard, and may be `account.*` or `auth.*`. A guard's sign-in and
account pages are always on the same host, so its session cookie stays host-only. The preset never
sets `SESSION_DOMAIN` or a cookie for the parent domain, and you should not either. Move the sign-in
pages to the host, and the account area follows:

```php
// config/laranail/authkit-preset.php
'domain' => 'account.example.com',
'prefix' => ['web' => ''],
```

```php
AuthPreset::account()->path('')->register();   // account.example.com/profile
```

`domain()` may name that host, which documents the intent. Any other value, such as
`account.example.com` while sign-in is on `auth.example.com` or on every host, is refused as the
routes load. An empty path needs a guard with a host of its own.

Staff can have their own host:

```php
AuthPreset::addGuard('staff')->model(Staff::class)->domain('admin.example.com')->register();
AuthPreset::account('staff')->register();       // admin.example.com/account
```

A second guard on the main host gets its name in front: `staff/account`, served from that guard's
session.

## Names and usernames

`names('first_name', 'last_name')` edits those two columns in place of `name`. With `name`, the
profile page saves through the application's `UpdatesUserProfileInformation` action. With split
names it saves the columns itself, because AuthKit's action writes `name`. Registration still asks
for `name`.

The username page appears when `laranail.authkit.login.identifiers` includes `username`. The
`username` column is yours, and AuthKit's history and cooldown settings apply. With
[`laranail/username`](https://github.com/laranail/username) installed, its policies and reserved
names apply too.

Password rules are AuthKit's, including `laranail/password` when it is installed and turned on.

## Security questions

The page appears when AuthKit has security questions and
`laranail.authkit.security_questions.enabled` is on. It needs the first AuthKit release after
0.7.0-rc.5, and AuthKit's migration:

```bash
php artisan vendor:publish --tag=laranail::authkit-security-question-migrations
```

Saving replaces the earlier answers, which are never shown again. Answers can be guessed or looked
up, so use them on top of another proof, never as the only way back into an account.

## Views

The new pages are `account-profile`, `account-username`, `account-email`,
`account-security` and `account-security-questions`;
override them like any other page. The navigation is the `account-nav` component. A layout or
`dashboard-layout` component published before this release does not include it, so publish the views
again or add `<x-laranail-authkit-preset::account-nav />`.

---

[← Docs index](../README.md#documentation)
