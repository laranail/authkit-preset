# Password updates

With `Features::updatePasswords()` enabled, these authenticated web routes are registered under the web prefix:

| Route                                              | Behavior                                                                                     |
|----------------------------------------------------|----------------------------------------------------------------------------------------------|
| `GET /auth/user/password` (`user-password.edit`)   | Renders the supplied password-update page.                                                   |
| `PUT /auth/user/password` (`user-password.update`) | Requires the current password and accepts the replacement through authkit's Fortify action. |

Both use the configured web middleware and `auth:<AUTHKIT_PRESET_GUARD>`. The password update submission is throttled by the named `laranail-authkit-preset-password-update` limiter, counted separately per account and per client IP, and a wrong current password counts toward Auth Kit's account lockout. The Blade form must be CSRF-protected and submit the expected current-password, password, and password-confirmation fields. Publish it for presentation changes; change the Auth Kit action as well when adding application-specific password policy or persistence behavior.

## Confirming the password

Pages behind `password.confirm` send the holder to `GET /auth/user/confirm-password` first. Besides
the password, that page offers an emailed code, which AuthKit accepts only from an account with no
password of its own, such as one a provider created. Password confirmation is throttled by the named
`laranail-authkit-preset-password-confirmation` limiter per account and per client IP, and a wrong
password counts toward Auth Kit's account lockout:

| Route | Behavior |
|---|---|
| `POST /auth/user/confirm-password/code` (`password.confirm.code`) | Emails a code to the account's own address, under AuthKit's cooldown and daily cap; a refusal shows on the page. |
| `POST /auth/user/confirm-password/code/verify` (`password.confirm.code.store`) | Checks the code through AuthKit's `PasswordConfirmationsInterface::confirmWithCode()` and records the same session proof a password would. |

A wrong code counts against the account's code budget, not its sign-in lockout, so someone who cannot
read the mailbox cannot lock its owner out.

## After a change

A successful change clears the remember token, revokes personal tokens when available, and asks compatible guards to log out other devices. The API equivalent, `PUT /api/auth/user/password`, requires API and password-update features plus `auth:sanctum`; it returns JSON rather than rendering the page. See [API routes](api-routes.md). Removing the feature removes both web routes and the API endpoint, but does not revoke existing sessions or tokens.

---

[← Docs index](../README.md#documentation)
