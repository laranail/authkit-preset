# Session lock and signed-in devices

Two pages for a signed-in browser, on top of AuthKit's
[session lock](https://github.com/laranail/authkit/blob/main/docs/sessions.md) and
[browser sessions](https://github.com/laranail/authkit/blob/main/docs/browser-sessions.md). Both are
always registered; neither has a feature switch.

## The lock page

AuthKit can lock a browser without signing it out: after `AUTHKIT_SESSIONS_IDLE_LOCK_MINUTES`
without a request, or at once from the **Lock** item in the menu. A locked browser keeps its
session, so nothing it had open is lost and no second factor is asked again. It also ends a browser
`AUTHKIT_SESSIONS_ABSOLUTE_LIFETIME_MINUTES` after sign-in, used or not. Both settings are off until
an application sets them.

The preset's account pages ask AuthKit about the browser on every request, through
`RequireUnlockedSession`:

- **Locked:** the browser goes to the lock page, and back to the page it asked for once unlocked.
- **Ended:** AuthKit has already signed it out. It goes to the sign-in page, which says why.
- **A request that expects JSON**, such as the passkey ceremony's, gets AuthKit's own answer: `423`
  with `session_locked`, or `401` with `session_expired`.

| Route | Behavior |
|---|---|
| `GET /auth/user/lock` (`user-lock.show`) | The lock page. An unlocked browser is sent on to the page it asked for, or the after-login page. |
| `POST /auth/user/lock` (`user-lock.store`) | Locks this browser now. |
| `POST /auth/user/unlock` (`user-lock.unlock`) | Unlocks with the account's password. |
| `POST /auth/user/unlock/code` (`user-lock.code`) | Emails a code to the account's own address, under AuthKit's cooldown and daily cap. |
| `POST /auth/user/unlock/code/verify` (`user-lock.code.unlock`) | Unlocks with that code, for an account with no password of its own. |

A wrong password counts toward the account's sign-in lockout, and a wrong code against its code
budget, as on AuthKit's API. A locked browser left on a desk cannot be used to guess either. Once the
account itself locks, the page says so; a password reset is what opens it again.

A locked browser can still reach the lock page, sign out, confirm its password and verify its email
address. Every other signed-in page of the preset is behind the lock, and
`tests/Feature/SessionLockPageTest.php` fails when a new one is not.

## Signed-in devices

`GET /auth/user/sessions` (`user-sessions.index`) lists the browsers signed in to the account, with
this one marked. Each other browser has its own **Sign out** button, and several can be chosen with
their checkboxes and signed out together. `DELETE /auth/user/sessions` (`user-sessions.destroy`)
takes the chosen handles. Two buttons cover the rest:
`DELETE /auth/user/sessions/others` (`user-sessions.others.destroy`) keeps this browser, and
`DELETE /auth/user/sessions/all` (`user-sessions.all.destroy`) signs it out too. All these routes are behind a fresh password confirmation, which an account with
no password gives with an emailed code. That stops a hijacked session from signing its owner's other
browsers out of the way.

A browser is named by its handle, an HMAC of its session id. The id itself, which would let anyone
holding it ride that session, never reaches the page. This browser cannot be picked: signing out of
it is the logout button. A handle for another account's session, or one already gone, signs nothing
out.

Signing a device out also cycles the account's remember-me token, as AuthKit's API does, so the
device cannot sign straight back in with its cookie. This browser keeps its session, but asks for the
password again once that session ends.

Only the `database` session driver keeps the rows the list reads. With any other driver the page says
so, rather than showing an empty list that reads as "no other devices".

## Published routes

An application that published the route file (`routes/laranail-authkit-preset-web-mount.php`) before
these pages existed keeps its own copy. Neither page, nor the lock check on the account pages, is in
that copy until it is published again or edited by hand.

---

[← Docs index](../README.md#documentation)
