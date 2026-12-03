# AGENTS.md

Koma mobile is the phone app for Koma, an open-source social network for anime fans. It is a
Laravel app on NativePHP Mobile 4.9 in SuperNative mode: every screen is a PHP class in
`app/NativeComponents` with an EDGE Blade view in `resources/views/native`, drawn as SwiftUI on
iOS and Jetpack Compose on Android. Everything a fan sees comes from the koma server's JSON API,
`/api/v1`, through `app/Services/KomaApi.php`.

Koma's rules live in the server repository's
[rulebook](https://github.com/vipertecpro/koma/blob/main/docs/rulebook.md). Read it first; it
wins over anything here. [README.md](README.md) explains how to run the app and
[docs/01-supernative.md](docs/01-supernative.md) how a screen is built.

## Mobile rules

- **Native only.** No web view, HTML, CSS, JavaScript, React, Inertia, Vite or Node. No UI,
  admin, animation, chart or player kits. If EDGE can't do something, say so and add it to
  "What EDGE can't do yet" in docs/01-supernative.md.
- **Licensed code.** Never read, edit or copy `vendor/` or `nativephp/`. Plugin APIs come from
  their pages on nativephp.com. Never commit `auth.json` or `.env`.
- **The API is the source of truth.** Don't invent endpoints; if a screen needs one, list it for
  the server. The app keeps no data of its own beyond the token (Keychain or Keystore), the app
  lock setting and drafts.
- **Security first.** Who can see what, spoilers stay covered until the fan has watched the
  episode or chooses to show one post, rate limits, and no private data in logs or toasts. Every
  screen except Home, Sign in, the lock screen and Not found is behind `signed-in` and
  `unlocked`. Press handlers take positions (integers), never strings the API sent. Links go
  through `Ui::path()` / `Ui::profile()`; scanned codes through `FanCard::handleFrom()`.
- **Every screen meets the rulebook's edge cases** through `App\Native\Screen`: no network or a
  slow one keeps the last screen with a clear retry; writes never vanish (drafts are kept per
  account); token expiry goes back to Sign in and keeps drafts; a 429 waits for `Retry-After`; an
  old app against a newer API still works; a broken picture shows the drawn fallback.
- **Native UX.** A tab bar, stacks with swipe back, full-width rows, pull to refresh, native
  sheets, menus and alerts, a haptic tap when something works, `<icon ios android>` with SF
  Symbols and Material names. No web shadows, hover states or focus rings.
- **The look comes from the brand.** Colours, type and spacing come from
  `resources/brand/tokens.json`, a copy of the server's `design/tokens.json`
  (`php artisan koma:brand`). Don't hard-code colours; a series screen wears its own colour with
  `SeriesTheme::wear()`.
- **Parity.** A feature is done only when it works on both the website and the app
  (`docs/parity.md` in the server repository).
- **People.** Use they/them for anyone whose pronouns aren't known.

## Before you commit

```bash
vendor/bin/pint
```

```bash
php artisan test
```

```bash
php artisan native:validate
```

```bash
gitleaks protect --staged
```

Every new screen gets a route in `routes/mobile.php`, a test that drives it with `Http::fake`,
and its guards (RoutesTest checks them).
