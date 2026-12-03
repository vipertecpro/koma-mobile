# Koma mobile

Koma's phone app for iOS and Android. It is a small Laravel (PHP) app built with
[NativePHP Mobile](https://nativephp.com/docs/mobile/4) 4.9 in **SuperNative** mode. NativePHP puts
a PHP runtime inside a native app. Each screen is a PHP class with a Blade view, and the phone
draws it as SwiftUI on iOS and Jetpack Compose on Android. There is no web view, React, Inertia,
Vite or Node in the app.

**Koma is two repositories:**

| Repository | What it holds |
|---|---|
| [vipertecpro/koma](https://github.com/vipertecpro/koma) | The server: the web app, the JSON API this app calls, The Desk, the database, and the [docs](https://github.com/vipertecpro/koma/tree/main/docs), including the [rulebook](https://github.com/vipertecpro/koma/blob/main/docs/rulebook.md). Built with Laravel for Rust. |
| vipertecpro/koma-mobile (this one) | The phone app. It has no database of its own: everything a fan sees comes from the server's API, `/api/v1`. |

[docs/01-supernative.md](docs/01-supernative.md) explains how a screen is built, and
[AGENTS.md](AGENTS.md) lists the rules for working on this repository.

## What the app does

A tab bar switches between Home, Series and Me. A screen opened from a tab slides in with a back
button, and you swipe back to leave it; on iOS the tab bar shows on the three tabs themselves. A
post's screen and the composer never show it, so it can't cover the box you write in.

- **Sign in**, with two-step sign-in. The token goes into the iOS Keychain or the Android Keystore.
  New to Koma? Sign up on the web first.
- **Home**: your 推し, a spotlight series, what you're watching, who was born today, and rails of
  series airing now, popular and highest rated. Guests see whether the app can reach Koma.
- **Series**: browse and search the catalogue, with lists, filters and A to Z. A series page has
  your watchlist entry (status, score, episodes watched), the story, its characters, its episodes
  and its real places, which you can stamp when you are within a kilometre of one.
- **Episodes**, behind the spoiler shield: the discussion stays covered until you mark the episode
  as watched, or choose to show one post.
- **Characters**: make one your 推し, wish them happy birthday on the day, and see the series they
  appear in and who they appear alongside.
- **Posts and comments**: write a post with up to four pictures (each with alt text), tag a series
  and episode, and mark it as a spoiler. Comment and reply in threads, and delete your own.
- **Profiles**: other fans' profiles and posts, Follow, and the followers and following lists.
- **Me and your fan card**: your profile and posts, and a QR fan card. Scanning a friend's card
  opens their profile; only Koma links are followed.
- **App lock**: optional Face ID or fingerprint after ten minutes away.

Every screen except Home and Sign in needs a signed-in fan. A path the app doesn't know shows "Not
in this app".

## How it talks to the API

`app/Services/KomaApi.php` calls the server from PHP on the phone, with the fan's token. Its
settings are in `config/koma.php`:

| Key | Meaning |
| --- | --- |
| `KOMA_API_URL` | The server's base URL. Default `https://koma.test`. |
| `KOMA_WEB_URL` | Where Koma's web links point (fan cards). Defaults to `KOMA_API_URL`. |
| `KOMA_API_CA` | The CA bundle that signs the server's TLS certificate (Herd's CA, locally). Leave it empty to use the system's CA store. Certificate checks can't be switched off. |
| `KOMA_API_TIMEOUT` | Seconds to wait before showing the app as offline. Default 3. |

Failed calls become exceptions in `app/Exceptions/Api`, and every screen handles them the same way
(`app/Native/Screen.php`):

- **No connection or a slow one**: a screen that has never loaded shows "Try again". A screen that
  has loaded keeps what it shows and says why in a toast.
- **401**: the app forgets the token and opens Sign in. What the fan was writing is kept for that
  account and comes back after they sign in again.
- **429**: the app waits as long as the server's `Retry-After` says (1 second to a day) and says
  how long. A refused write holds back only its own bucket (following, posting, stamps…); a
  refused read means the server's backstop is spent, so every call with the token waits, Home's
  connection check included.
- **403 at sign-in**: the email isn't verified yet. The server has emailed a code, so the app
  says to check the email and finish on the website, and never asks again by itself.
- **A `setup` token at sign-in**: the account is still in its welcome steps. Until the app has
  those screens (track G), it revokes the token at once and points the fan to the website.
- **404**: "This isn't on Koma" in place of the screen.
- **422**: the server's messages under the fields they belong to.

Signing out revokes the token on the server (`DELETE /api/v1/tokens/current`), forgets it on the
phone, turns off the app lock and the 推し's birthday reminder, and clears the session, drafts
included, deleting the picker's copies of their pictures. The server keeps only a SHA-256 hash of each token.

## On the phone itself

Eight NativePHP plugins are registered in
[`app/Providers/NativeServiceProvider.php`](app/Providers/NativeServiceProvider.php):

| Plugin | What Koma does with it | Where |
|---|---|---|
| Mobile UI | The EDGE elements every screen is drawn with | `resources/views/native` |
| Secure storage | The sign-in token and the app lock setting | `app/Services/TokenStore.php`, `AppLock.php` |
| Local notifications | The 推し's birthday every year at 9:00, and episode days | `app/Services/Reminders.php` |
| Background tasks | `koma:remind` checks for episodes due soon while the app is closed | `routes/console.php` |
| Geolocation | One GPS fix to measure the distance to a story's places, on the phone | `app/NativeComponents/SeriesShow.php` |
| Scanner | Reads a friend's fan card | `app/NativeComponents/FanCard.php` |
| Biometrics | The app lock | `app/NativeComponents/Locked.php` |
| Camera | Picks pictures for a post | `app/NativeComponents/PostCreate.php` |

Some of these are paid plugins, installed from NativePHP's plugin repository with your own
credentials, which Composer keeps in your global `auth.json`. Their licence doesn't allow
publishing their code, so `vendor/` and `nativephp/` stay out of git.

## The look

Koma's colours, type and spacing come from `design/tokens.json` in the koma repository, the one
file the website and this app both take their look from. This app keeps a copy in
`resources/brand/tokens.json`, and `config/native-ui.php` builds the NativePHP theme from it. To
refresh the copy:

```bash
php artisan koma:brand
```

It reads `../koma`, or `--from=/path/to/koma`, or `KOMA_DIR`. A series page wears that series' own
colour. The fonts (Geist, Geist Mono, Zen Kaku Gothic New and Shippori Mincho) are bundled in
`resources/fonts`.

## Run it

You need PHP 8.5, Composer, Xcode (iOS) or Android Studio (Android), and a Koma server to talk to.
Set one up by following the [koma README](https://github.com/vipertecpro/koma#readme); it serves
`https://koma.test`.

```bash
composer install
```

```bash
cp .env.example .env
```

```bash
php artisan key:generate
```

```bash
php artisan native:install both
```

`native:install` downloads NativePHP's PHP binaries and generates the native projects in
`nativephp/`, which git ignores. Run it again after upgrading `nativephp/mobile`. Then build,
install and launch (or `native:run android`):

```bash
php artisan native:run ios
```

`php artisan native:watch ios` copies your changes into the running app, and `./native` is a
shortcut for the `native:*` commands. Sign in with a fan from the server's seeders, such as
`demo@koma.test` (password `password`; local seed data only).

Things to know:

- `.env` is copied into the app, without the secret keys listed in `config/nativephp.php`. A real
  phone can't reach `koma.test` or read the Mac's Herd CA, so for a device build set
  `KOMA_API_URL` to an address the phone can reach and leave `KOMA_API_CA` empty. The iOS
  Simulator runs on the Mac, so it can.
- With a real version number, a build installed over an older one with the same
  `NATIVEPHP_APP_VERSION_CODE` keeps the old code. Use `NATIVEPHP_APP_VERSION=DEBUG` while you
  iterate, or raise the version code before each install.
- The iOS Simulator has no camera, so the fan card scanner needs a real device.

The app ID is `com.vipertecpro.koma`, the version 0.1.0.

## Checks

```bash
vendor/bin/pint --test
```

```bash
php artisan test
```

```bash
php artisan native:validate
```

Pint checks the code style, the tests drive every screen with the API faked by `Http::fake`, and
`native:validate` checks every screen's EDGE markup. The tests work the way a fan would
(`Native::visit('/@hikari')->tap('Follow')`) and check the API calls and the
native calls (toasts, haptics, the scanner) each screen makes.

## Platform limits

- There is no CallKit on iOS and no call service on Android. An incoming call can't ring like a
  phone call; it reaches a closed app as a push notification.
- Sockets, calls and camera or microphone capture work only while the app is in the foreground.
- There are no background uploads, so large uploads have to be chunked and resumable.
- iOS runs background tasks when it chooses (often overnight, never in Low Power Mode), so an
  episode reminder can arrive late on iOS. Android runs them about every six hours.
- What NativePHP's EDGE elements can't do yet is listed in
  [docs/01-supernative.md](docs/01-supernative.md#what-edge-cant-do-yet).
