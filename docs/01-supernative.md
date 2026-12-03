# 01. SuperNative: how a Koma screen is built

Koma mobile runs on NativePHP Mobile 4.9 in SuperNative mode. A PHP runtime lives inside the app
and stays alive while it runs. Each screen is a PHP class (a *native component*) with a Blade view
written in EDGE elements (`<column>`, `<text>`, `<list>`, `<button>`, and so on). NativePHP turns
that view into SwiftUI on iOS and Jetpack Compose on Android. Nothing is drawn in a web view, so
the app has no HTML, CSS or JavaScript.

This replaces the first version of the app, in which a single native screen held a full-screen
web view of Inertia and React pages. That version needed Node, Vite and a copy of the website's
React components, and it felt like a website on a phone.

## Where things are

| What | Where |
|---|---|
| The screens' routes and guards | `routes/mobile.php` |
| The screens | `app/NativeComponents/*.php`, each extending `App\Native\Screen` |
| Their views | `resources/views/native/*.blade.php`, shared pieces in `partials/` |
| The tab bar and title bar | `app/Native/Layouts/AppLayout.php` |
| The API client | `app/Services/KomaApi.php`, failures in `app/Exceptions/Api` |
| Token, app lock, reminders | `app/Services/TokenStore.php`, `AppLock.php`, `Reminders.php` |
| Brand and series colours | `app/Native/Brand.php`, `SeriesTheme.php`, `config/native-ui.php` |
| Formatting and checking API values | `app/Native/Ui.php` |
| Guards | `app/Http/Middleware` (`signed-in`, `signed-out`, `unlocked`) |

## A screen, start to finish

**The route.** `routes/mobile.php` registers each screen with `Route::native()`. Paths use
patterns (`handle`, `slug`, `number`, `post`, `direction`) so a malformed path never reaches a
screen. Every screen except Home, Sign in, the lock screen and Not found sits behind
`['signed-in', 'unlocked']`. The catch-all `/{missing}` comes last and shows "Not in this app".

```php
Route::native('/series/{slug}', SeriesShow::class)->middleware(['signed-in', 'unlocked'])->name('series.show');
```

`tests/Feature/RoutesTest.php` checks that every screen added later is guarded too, because the
test helpers open screens without running middleware.

**The class.** `mount()` reads the route (`$this->param('slug')`) and any data the screen before
passed (`$this->data('show')`), then loads what it shows. Public properties are the screen's
state; public methods are what its buttons call. `render()` returns the view.

**The view.** Buttons call methods with `@press="follow"`. A press handler passes positions in a
list (`@press="chooseList({{ (int) $index }})"`), never a string the API sent, so nothing from the
server ends up inside a handler. Links are built with `Ui::path()` and `Ui::profile()`, which
refuse anything that isn't a path inside the app.

**Navigation.** `navigate('/p/12')` pushes a screen (swipe back returns), `replace('/')` swaps
the current one, and `navigate($url, ['show' => true])` hands data to the next screen. After Sign
in or the lock screen, `pullIntended()` sends the fan where they were going, but only to a path
one of the app's screens answers.

## Loading, failing and the rulebook's edge cases

`App\Native\Screen` gives every screen three ways to call the API. They are how the app meets the
[rulebook's](https://github.com/vipertecpro/koma/blob/main/docs/rulebook.md) edge cases.

- `load(fn () => ...)` for what the screen shows. On failure it sets `$failure`, and
  `partials/failure.blade.php` draws it in place of the content: offline with "Try again", not
  found, or signed out. Once the screen has shown its content (`$loaded`), a failed refresh keeps
  it and says why in a toast. Lists of posts and comments, and Home's shelves, keep what they
  showed the same way. **No network or a slow one keeps the last screen, with a clear retry.**
- `optional(fn () => ...)` for a panel the screen can do without, such as a rail on Home. It
  returns null on failure and leaves the rest alone.
- `act(fn () => ...)` for a button press. Field errors land in `$fieldErrors` for the form;
  anything else is a toast, and the screen stays as it was.

Whichever is used:

- **Token expiry.** A 401 forgets the token and opens Sign in. Posts and comments keep their
  drafts with `keepDraft()`, filed under the fan's handle, so the same fan gets them back after
  signing in again and a different fan never sees them. **Writes never vanish:** a draft is kept
  before it is sent and dropped only when the server has it. The session lasts 30 days on the
  phone (`config/session.php`), and if it has forgotten the handle while a token is held, the app
  asks `/me` once. Signing out drops every draft and deletes the picker's copies of its pictures.
- **429.** `KomaApi` reads `Retry-After` (clamped to 1 second to a day, 60 if missing) and keeps
  the wait per bucket, named as in koma's `src/routes/throttles.rs`. Until then it refuses calls
  to that bucket, saying how long to wait. Reads share the `api` backstop, which every call with
  a token counts against, so a refused read holds back everything but signing in and out; a
  refused write (a daily follow or post limit) holds back only that write.
- **An old app against a newer API.** `KomaApi` reads only the fields it needs and checks their
  types; fields it doesn't know are ignored, and a missing optional field leaves its panel out.
  A response of the wrong shape is a `bad_payload` failure, not a crash.
- **An artwork 404.** `partials/poster` and `partials/portrait` draw the series' title or the
  character's name on the series' colour, with the picture on top. A missing or broken picture
  still leaves a tile with the name on it.

## Native calls and events

Plugins are called from PHP and answer with events, which a screen listens for with the
`#[On(Event::class)]` attribute.

```php
public function scan(): void
{
    Scanner::scan()
        ->prompt("Point at a friend's Koma fan card")
        ->formats(['qr'])
        ->id('fan-card');
}

#[On(CodeScanned::class)]
public function scanned($data = null, $format = null, $id = null): void
{
    if ($id !== 'fan-card') {
        return;
    }
    // FanCard::handleFrom() accepts only https links to Koma's own host and a /@handle path.
}
```

- **Location** (`SeriesShow`): one fix, and the distance to each place is measured on the phone.
  The fan's position is never sent; only the stamp is.
- **Camera** (`PostCreate`): the picker copies pictures into the app's `Gallery/` folder. Before
  uploading, the app checks each path is a real file in that folder, at most 10 MB, and a
  picture by its contents, and it deletes its copies once the post is published.
- **Biometrics** (`Locked`): the lock screen asks for Face ID or a fingerprint; the `unlocked`
  guard sends every other screen there after ten minutes away.
- **Haptics**: `haptic()` taps when something the fan did has worked (a stamp, a follow, a post).
- **Toasts and alerts**: `say()` for a short message that VoiceOver and TalkBack read out;
  `Dialog::alert()` with an id to confirm a delete.

## The look

- The theme is built from `resources/brand/tokens.json`, a copy of the koma repository's
  `design/tokens.json` (`php artisan koma:brand`). `tests/Feature/BrandTest.php` checks every
  brand colour lands on a theme token, in light and dark.
- Screens about one series implement `WearsSeriesColour` and wear its colour with
  `SeriesTheme::wear()`; every other screen resets to Koma's sakura when it mounts or resumes.
- A font file holds one weight and iOS won't fake a bold, so bold text names its own file
  (`font="sans-bold"`) instead of a bold class.
- Icons use `<icon ios="..." android="...">` with SF Symbols and Material names.
- There are no hover states, focus rings or web shadows: the platform draws pressed states and
  focus itself.

## Testing

Tests drive screens the way a fan would and fake the API with `Http::fake`:

```php
Native::visit('/@hikari')
    ->tap('Follow')
    ->assertSet('following', true)
    ->assertNativeCalled('Device.Vibrate');
```

- `Native::visit()` opens a route; `Native::test(Screen::class, data: [...])` opens a screen
  with data from the screen before.
- `->tap('label')` presses a button by its label or accessibility label; `->call('method')` and
  `->input('property', 'value')` do the rest.
- `->emitNative(CodeScanned::class, [...])` plays a plugin's answer.
- `assertNavigatedTo`, `assertReplacedWith`, `assertNoNavigation`, `assertNativeCalled('Dialog.Toast')`,
  `assertScanRequested` and `assertMediaPicked` check what the screen did.
- `Http::preventStrayRequests()` is on for every test, so a test that forgets a fake fails.

## What EDGE can't do yet

These are the gaps found while building the app. Each has a workaround in place.

- **No bottom bar.** `<bottom-bar>` isn't an element in 4.9, so the comment composer sits at the
  foot of the screen in a bordered column instead of above the keyboard. The post's screen and the
  composer hide the tab bar (`hidesTabBar()`), which would otherwise float over that column.
- **Swipe actions** work only on `<list-item>` rows directly inside `<list>`. Post cards are custom
  rows, so deleting a post is a button on the post's own screen.
- **Pull to refresh** on `<list>` (`on-refresh`) is iOS-only. Android uses `<refreshable>` on a
  scroll view, or a refresh button.
- **No autofill hints** on text inputs, so the password manager doesn't offer the Koma password on
  Sign in.
- **No event when the app comes back to the foreground**, only when a screen resumes. The app
  lock checks on each navigation instead.
- **No absolute positioning** on a canvas. The fan card's QR code is drawn as rows of rectangles,
  encoded on the phone with `bacon/bacon-qr-code`, because EDGE can't show the server's SVG.
- **Local pictures**: the post composer previews picked pictures with a `file://` source, which
  hasn't been checked on a device yet.
- **The tab highlight follows the path, not the stack.** Where the tab bar shows on a pushed
  screen, a post opened from Me (`/p/12`) highlights Home, because its path isn't under `/me`.
- **Changing the theme while the app runs.** `Theme::reset()` doesn't reach screens already
  drawn and drops the bundled fonts, so `SeriesTheme` merges Koma's own colours back instead.

Dark mode was checked on the iOS Simulator. Not checked yet: Android, Face ID on a device, whether
text follows the phone's text size setting, and whether anything animates against Reduce Motion
(the app adds no animations of its own).
