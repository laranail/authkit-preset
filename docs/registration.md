# Registration

With package routes enabled, the preset supplies Blade pages and Fortify-backed form handlers under `/auth` by default:

| Flow         | Method and path                 | Access | Result                                                                                      |
|--------------|---------------------------------|--------|---------------------------------------------------------------------------------------------|
| Registration | `GET` / `POST` `/auth/register` | Guest  | Creates a user and redirects to `AUTHKIT_PRESET_AFTER_REGISTRATION` (`/dashboard` by default). |

`POST /auth/register` is limited to ten requests per minute and, when bot protection is enabled, is also validated by the preset CAPTCHA middleware. It redirects successful registrations to `AUTHKIT_PRESET_AFTER_REGISTRATION` (`/dashboard` by default); the selected guard must be able to authenticate the chosen user model. `Features::registration()` determines whether the route, the Fortify registration view, and registration links in the supplied login view are registered:

```php
'features' => [
    Features::registration(),
],
```

The form shows the password rules under the field, from AuthKit's
`AuthKit::passwordRequirements()`: the minimum length, any composition rules of the application's
own policy, and the breach check. They follow AuthKit's password settings, so the text changes when
an administrator changes the policy. The reset and change-password forms show the same list.

It asks for what AuthKit requires: with `laranail.authkit.registration.require_name` false the name
is labelled optional, and with `laranail.authkit.registration.confirm_password` false the
confirmation field is not shown at all, because asking twice while accepting once checks nothing.

AuthKit's registration policy decides too. With `AUTHKIT_REGISTRATION_ENABLED=false`, or an
application's own `RegistrationPolicyInterface` refusing password registration, the login page
drops its register link and the register page says registration is closed instead of showing a form
every submission of which would be refused. Provider sign-up has its own setting, so the social
buttons stay. A published copy of either view keeps this only if it keeps the `@inject` line and the
condition.

Removing the feature removes its preset routes. Remove links from published views and ensure application middleware does not expect a route that is no longer present. Set the guard with `AUTHKIT_PRESET_GUARD`; it must match the guard used by the intended user provider.

The supplied form submits `name`, `email`, `password`, and `password_confirmation`. Auth Kit requires a unique email, lowercases it before storage, and applies Laravel's default password rules. If the selected user model requires verified email, ensure mail and [email verification](email-verification.md) are configured before allowing users into verification-protected application pages.

Registration is not an API endpoint by itself: `POST /api/auth/register` is supplied by the enabled core API and returns a token from the configured issuer instead of redirecting. Publish views to change labels, layout, fields, or navigation; a published guest form must retain CSRF and CAPTCHA handling when applicable. For headless behavior, see authkit's [registration guide](https://github.com/laranail/authkit/blob/main/docs/registration.md).

---

[← Docs index](../README.md#documentation)
