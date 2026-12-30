# Passkeys

Enable passkeys against the authenticatable model that will own the credentials:

```bash
php artisan laranail::authkit-preset.install --passkeys --model='App\Models\User'
npm install
npm run build
php artisan migrate
```

The installer configures Tailwind to scan preset package views. If your app uses a custom CSS entry point, add the package view `@source` glob from the [installation guide](installation.md) before rebuilding assets.

The installer adds authkit's `PasskeyAuthenticatable` trait and the Fortify interface to the chosen model, publishes authkit's tables migration (which creates the passkeys table with the others), installs `@laravel/passkeys`, and wires `resources/js/passkeys.js` into the application's Vite entry. Do not skip the asset build: the Blade login and management controls require this browser client.

## User experience

The login page displays a passkey action when this feature is enabled; the browser client tests WebAuthn support and also attempts supported conditional/autofill login. It uses Fortify's canonical passkey options and assertion endpoints, which are separate from `/auth/login` and are registered by Fortify/Passkeys rather than this preset route file. A successful ceremony follows the redirect returned by that endpoint, otherwise the client reloads the page. Errors are rendered in the form rather than exposed as raw browser exceptions.

Authenticated users manage credentials at `GET /auth/user/passkeys` (`user-passkeys.index`). This route uses the configured web middleware and `auth:<AUTHKIT_PRESET_GUARD>`, then the page lists passkeys, registers a named credential, and deletes one through the canonical Fortify endpoints. It is registered only when `Features::passkeys()` is enabled. Passkey management is not exposed through the preset API route file, and passkey login does not issue a Sanctum token.

The preset's browser client follows a `redirect` from those endpoints only when it stays on the
current origin; anything else reloads the page.

## Updating the browser client

`resources/js/passkeys.js` is a copy in your application, so upgrading the package does not change
it. Run the installer again with `--passkeys`: when your copy differs from the shipped one it warns
and leaves it alone. Add `--force` to back it up to `passkeys.js.bak` and replace it, then rebuild
assets. `--force` also overwrites other installed files, so preview with `--dry-run` first.

## Relying-party configuration

Set the relying-party ID and allowed origins in `config/fortify.php`. `APP_URL`, the browser origin, TLS certificate, and relying-party ID must agree; a production credential cannot be used from an unrelated local origin. Keep the Vite entry and CSRF meta tag in the Blade layout, because deletion uses an authenticated CSRF-protected request.

Passkey login creates a web session; it is not a Sanctum API token flow. For migration ownership and WebAuthn implementation requirements, see authkit's [passkey guide](https://github.com/laranail/authkit/blob/main/docs/passkeys.md).

---

[← Docs index](../README.md#documentation)
