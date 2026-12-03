<?php

use App\Native\Layouts\AppLayout;
use App\NativeComponents\CharacterShow;
use App\NativeComponents\Episode;
use App\NativeComponents\Home;
use App\NativeComponents\Locked;
use App\NativeComponents\Login;
use App\NativeComponents\Me;
use App\NativeComponents\PostCreate;
use App\NativeComponents\PostShow;
use App\NativeComponents\SeriesBrowse;
use App\NativeComponents\SeriesShow;
use App\NativeComponents\WebShell;
use Illuminate\Support\Facades\Route;

/*
| The app's screens. Each is a PHP class in app/NativeComponents with a Blade view in
| resources/views/native, drawn by SwiftUI on iOS and Jetpack Compose on Android.
|
| NativePHP loads this file on a device, in tests and in native:* commands. Middleware runs
| on every navigation to a screen (docs: the-basics/middleware), so the guards are the same
| ones the API's answers rely on: signed-in (a token is stored), signed-out, and unlocked
| (the Face ID / fingerprint lock, when it's on).
|
| Screens in the AppLayout group get the title bar and the Home / Series / Me tab bar.
| Sign in and the lock screen stand alone.
*/

Route::pattern('handle', '[A-Za-z0-9_.]+');
Route::pattern('slug', '[A-Za-z0-9-]+');
Route::pattern('number', '[0-9]{1,5}');
Route::pattern('post', '[0-9]{1,12}');

Route::native('/login', Login::class)->middleware('signed-out')->name('login');
Route::native('/locked', Locked::class)->middleware('signed-in')->name('locked');

Route::nativeGroup(AppLayout::class, function () {
    Route::native('/', Home::class)->middleware('unlocked')->name('home');

    Route::native('/series', SeriesBrowse::class)->middleware(['signed-in', 'unlocked'])->name('series.index');
    Route::native('/series/{slug}', SeriesShow::class)->middleware(['signed-in', 'unlocked'])->name('series.show');
    Route::native('/series/{slug}/episodes/{number}', Episode::class)->middleware(['signed-in', 'unlocked'])->name('episodes.show');
    Route::native('/characters/{slug}', CharacterShow::class)->middleware(['signed-in', 'unlocked'])->name('characters.show');
    Route::native('/p/{post}', PostShow::class)->middleware(['signed-in', 'unlocked'])->name('posts.show');
    Route::native('/compose', PostCreate::class)->middleware(['signed-in', 'unlocked'])->name('posts.create');
    Route::native('/me', Me::class)->middleware(['signed-in', 'unlocked'])->name('me');
});

// The web view the app opened before its screens were native. Removed once every screen is.
Route::native('/shell', WebShell::class);
