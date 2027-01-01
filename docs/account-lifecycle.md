# Sign-up questions, onboarding and account data

The preset draws what AuthKit declares. The declarations are in AuthKit's
`docs/account-lifecycle.md`.

## Sign-up questions

Fields declared with `->signup()` appear on the register page. In your own register view or design,
add `<x-laranail-authkit-preset::signup-fields />`.

## Onboarding

A step with fields is answered at `{prefix}/onboarding/{step}`. Only its declared fields reach
`save()`. A step with its own `url()` is yours to draw. Put `laranail-authkit-onboarded` after
`auth` on the pages that need a finished account, and not on the onboarding pages.

## Account data and closing

Off by default:

```php
AuthKit::configure()->preset(fn (PresetSetup $preset) => $preset->features(
    Features::login(), Features::logout(), Features::accountLifecycle(),
));
```

List the other features you use beside it. `{prefix}/user/account` then lets a person download their
data and close their account, after confirming their password. Closing asks for the password again
and cannot be undone. To clean up your own records, listen to AuthKit's `AccountDeleting` event:

```php
AuthKit::configure()->on(AccountDeleting::class, CloseWorkspaces::class);
```

---

[← Docs index](../README.md#documentation)
