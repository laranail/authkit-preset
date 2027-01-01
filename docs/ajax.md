# Forms without a page load

The pages can send their forms with fetch, show errors beside the fields and report in toasts.
It is off by default.

## Turn it on

```php
AuthKit::configure()->preset(fn (PresetSetup $preset) => $preset->ajax());
```

Or set `AUTHKIT_PRESET_AJAX=true`. Then publish the assets:

```bash
php artisan vendor:publish --tag=laranail::authkit-preset-assets
```

Alpine's CSP build is included. If your own bundle already loads Alpine on these pages, use
`->ajax(alpine: false)`.

## What changes

Only the envelope. The same route, CSRF check, throttles, captcha and validation answer; a request
carrying `X-AuthKit-Ajax: 1` gets the redirect as JSON (`{"redirect": …}`) or the form's errors
(422, `{"message": …, "errors": …}`), never cached. Without JavaScript every form submits as before.

The script:

- sends only same-origin POST forms that carry a CSRF token, and follows only `http(s)` redirects;
- writes server text as text, never as HTML;
- ignores a second submit while one is in flight, and never resends on its own;
- keeps an error toast until dismissed.

Opt a form out with `data-authkit-ajax="off"`. In your own layout or design, add
`<x-laranail-authkit-preset::ajax />` before `</body>`.

---

[← Docs index](../README.md#documentation)
