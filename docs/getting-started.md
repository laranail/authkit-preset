# Getting started

Install, run the installer, and sign in — the shortest path to a working auth UI.

## Install and scaffold

First add the host Composer repositories from [Installation](installation.md).

```bash
composer require laranail/authkit-preset
php artisan laranail::authkit-preset.install
```

The installer asks which preset features you want and which model to authenticate. Non-interactively:

```bash
# @credential-literal-exempt: a boolean installer feature flag, not a value
php artisan laranail::authkit-preset.install --no-interaction --password-reset \
    --stack=blade --api --email-verification --passkeys \
    --model='App\Models\User'
```

It publishes the config, adds the traits and interfaces your selected features need to the model,
publishes the account lockout migration every install needs plus only the migrations those features
require, and writes the environment variables. An AuthKit that hands the migrator its own migrations
creates those tables from `php artisan migrate` too; a published copy keeps the shipped file name,
so nothing runs twice. For the
recommended social-login integration, install `laranail/authkit-social-login` and run its installer;
the preset then renders its buttons on the login and registration pages.

```bash
php artisan migrate
npm install
npm run build
```

## Sign in

Visit `/auth/register`, then `/auth/login`. Routes are registered by the package, so there is
nothing to wire.

## What you get

| Route | Purpose |
|---|---|
| `GET  /auth/login` · `POST /auth/login` | Blade login |
| `GET  /auth/register` · `POST /auth/register` | Registration |
| `POST /auth/logout` | Sign out |
| `/auth/forgot-password` · `/auth/reset-password` | Password reset |
| `/auth/email/verify` | Email verification |
| `/auth/user/profile-information` · `/auth/user/password` | Account management |
| `/api/auth/*` | Sanctum token endpoints |

## Making it yours

Publish the views and edit them; the package falls back to its own copies for anything you have not
published:

```bash
php artisan vendor:publish --tag=laranail::authkit-preset-views
php artisan vendor:publish --tag=laranail::authkit-preset-lang
```

To check the result against your application, publish the acceptance suite
(`--tag=laranail::authkit-preset-tests`); see [Testing](testing.md#check-your-applications-sign-in).

A published guest form must keep its `@csrf` and, where bot protection is on, its `<x-captcha />`.

## Where to go next

- [Configuration](configuration.md) — features, prefixes, guard, redirects
- [Route configuration](route-configuration.md) — package routes vs published routes
- [Customization](customization.md) — views, layouts, translations
- [Architecture](architecture.md) — what belongs here and what belongs in the core

---

[← Docs index](../README.md#documentation)
