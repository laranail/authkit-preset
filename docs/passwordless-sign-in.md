# Sign-in with an emailed code

A person asks for a code, enters it, and is signed in to a browser session.

## Turn it on

Enable AuthKit's passwordless sign-in (`laranail.authkit.passwordless.enabled`). The sign-in page then
offers "Email me a sign-in code", and these routes appear on the mount of AuthKit's guard
(`laranail.authkit.guard`):

| Route | Does |
|---|---|
| `GET`, `POST {prefix}/login/code` | Ask for a code |
| `GET`, `POST {prefix}/login/code/verify` | Enter it |

## What to expect

The answer to asking for a code is the same whether or not the address is registered. A code proves a
mailbox or a number and is never the second factor: an account with two-factor authentication goes on
to the second-factor page.

---

[← Docs index](../README.md#documentation)
