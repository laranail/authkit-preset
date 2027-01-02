# Customization

Publish only the resources the application needs to alter:

```bash
php artisan vendor:publish --tag=laranail::authkit-preset-config
php artisan vendor:publish --tag=laranail::authkit-preset-routes
php artisan vendor:publish --tag=laranail::authkit-preset-views
```

The route tag writes `routes/laranail-authkit-preset-web.php` and its companions `routes/laranail-authkit-preset-web-mount.php` and `routes/laranail-authkit-preset-web-account.php` (the [account area](account-area.md)). Keep the files together; require only the entry file. A route entry published before the account area existed does not load it: publish the route files again, or add the `web-account` require from the package's `routes/web.php`. The core owns the API routes. Set `laranail.authkit-preset.routes.mode` to `published`, then require the published files from the application's route bootstrap; otherwise the provider intentionally does not load them. Load the published web file once; do not also load the package copy. Views are published to `resources/views/vendor/laranail/authkit-preset`, with pages in `blade/` and shared components in `components/`. This preserves the `blade.login` and component paths Laravel actually resolves.

## Branding

The auth pages show the product's name, logo, favicon and primary colour from
`laranail.authkit-preset.branding`, without publishing a view:

| Setting | Env | Accepts |
| --- | --- | --- |
| `branding.name` | `AUTHKIT_PRESET_BRAND_NAME` | Any text, escaped. Null uses `app.name`. |
| `branding.logo_url` | `AUTHKIT_PRESET_BRAND_LOGO_URL` | An `https://` URL or a path on this site. Shown above the card. |
| `branding.favicon_url` | `AUTHKIT_PRESET_BRAND_FAVICON_URL` | An `https://` URL or a path on this site. |
| `branding.primary_color` | `AUTHKIT_PRESET_BRAND_PRIMARY_COLOR` | `#rgb` or `#rrggbb`. Replaces the indigo of buttons, links and focus rings. |
| `branding.hover_color` | `AUTHKIT_PRESET_BRAND_HOVER_COLOR` | `#rgb` or `#rrggbb`. Defaults to the primary colour. |

A value that is not one of those is ignored, never printed: `javascript:`, `data:` and
protocol-relative URLs, plain `http://`, and anything that is not a hex colour. Branding is data the
layout reads; it writes no file and renders no SVG markup. The colour works by redefining Tailwind
4's `--color-indigo-500` and `--color-indigo-600`, which every indigo class in the shipped views
reads, so a published view keeps it as long as it keeps those classes.

## Code fields

Every page that asks for a six-digit code (the emailed code on the confirm-password and locked-session
pages, and authenticator setup) uses `<x-laranail-authkit-preset::code-input>`, a thin wrapper over the
`field` component of `laranail/otp`, in the look set by
`laranail.authkit-preset.code_input.variant` (`AUTHKIT_PRESET_CODE_INPUT`):

| Variant | Looks like | Notes |
| --- | --- | --- |
| `grouped` (default) | `123 456` in one field | Easy to read back from a phone. |
| `segmented` | six boxes | Moves on as digits are typed; a paste fills all six. |
| `single` | one spaced field | The closest to the field before 0.4. |
| `masked` | dots | For a screen other people can see. |

An unknown name throws, because the otp component would throw on it while a person waits at the
page. Each variant is a real `<input name="code">`, so a form submits without JavaScript. Paste
cleanup, grouping and submit-when-full come from otp's script, which the layout links once it is
published (the installer does this; by hand, `php artisan vendor:publish --tag=laranail::otp-assets`).
`laranail.authkit-preset.code_input.engine` (`AUTHKIT_PRESET_CODE_ENGINE`) chooses the script: `vanilla`
(default) is otp's own `otp.js`; `alpine` renders Alpine directives for an application that already runs
Alpine and registers otp's plugin (`Alpine.plugin(otpAlpine)`, see otp's Alpine recipe). To restyle the
block, pass `class` to the wrapper, or publish the views and edit `components/code-input.blade.php`;
the markup inside is otp's.

The sign-in challenge stays a plain field, because it also takes a recovery code of up to 21
characters, which a fixed-length input cannot hold.

## Modal and two-factor setup components

The authenticator setup page is built from small components you can use on any page of your own, each
`<x-laranail-authkit-preset::name>`:

| Component | What it is |
| --- | --- |
| `modal` | A native `<dialog>` with a title, a close button and a scrollable body. Props: `id`, `title`, `open`, `close-url`, `width`, `close-label`; a `footer` slot holds the buttons. Escape, the backdrop and the close button go to `close-url` when it is set, otherwise they just close it. |
| `steps` and `step` | A numbered list with round markers; `step` wraps one step's content. |
| `secret-key` | A monospace value with a copy button. Props: `value`, `group-size`, `copy-label`, `copied-label`. |
| `alert` | A tinted notice. `type` is `info`, `warning`, `danger` or `success`; any other name throws. |
| `two-factor-setup` | The full authenticator modal: QR code, the two steps, the secret key, a six-box code field and Cancel and Activate buttons. Props: `qr-code-svg`, `secret`, `action`, `cancel-url`, `title`, `notice`, `variant`, `apps`. |

The script that opens modals and copies secrets (`behaviors`) is included by `modal` and runs once per
page. `two-factor-setup` shows no warning unless you pass `notice`, because what happens to other
sessions on activation depends on your application. `code-input` takes a `variant` prop that overrides
the configured look for one field, and the setup modal uses `size="lg"`, which `laranail/otp` 0.4 draws
as large boxes (on 0.3 the boxes keep the default size).

## Upgrade published forms

Back up application-owned changes before republishing. Older releases copied pages directly into
the override root, although Laravel renders `blade.<page>`; those copies were not being used.
Move customized pages into `blade/` and merge the current templates, including the new profile
pending-status controls and `verify-email-change.blade.php`. Publish the view tag to obtain both
pages and components. Use `--force` only when you intend to replace existing application copies.
If routes were published previously, republish/merge both route files and require the entry once.

The profile and email-change forms use `AuthPreset::routeNameForCurrentRoute()` so their actions
stay on the signed-in guard's mount. Preserve that behavior in custom forms and redirects. Test
verification from the delivered email through the CSRF-protected confirmation form, and test
resend, cancellation, expired links and addresses claimed by another account.

Use `AUTHKIT_PRESET_AFTER_LOGIN`, `AUTHKIT_PRESET_AFTER_REGISTRATION`, and `AUTHKIT_PRESET_AFTER_LOGOUT` for simple redirect changes. Social routes and their redirect settings belong to `laranail/authkit-social-login`. Publish views for preset UI changes, and publish routes/controllers when preset behavior, middleware, response format, validation, token abilities, CAPTCHA policy, or authorization policy changes.

The shipped Blade views refer to vendor-scoped routes such as `laranail-auth.login`, `laranail-auth.register`, `laranail-auth.password.request`, `laranail-auth.logout`, and the passkey routes. Preserve those names or update all links, forms, JavaScript data attributes, and tests after renaming them. A published guest login, registration, or reset form must keep its CSRF token and include the `captcha` input when bot protection is enabled. After customisation, clear configuration/view caches as appropriate and run `php artisan route:list` to confirm that the app owns the expected routes.

---

[← Docs index](../README.md#documentation)
