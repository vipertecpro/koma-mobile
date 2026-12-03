<?php

use App\Native\Layouts\AppLayout;
use App\NativeComponents\CharacterShow;
use App\NativeComponents\Connections;
use App\NativeComponents\Conversation;
use App\NativeComponents\ConversationSettings;
use App\NativeComponents\Episode;
use App\NativeComponents\FanCard;
use App\NativeComponents\ForgotPassword;
use App\NativeComponents\Home;
use App\NativeComponents\Inbox;
use App\NativeComponents\Join;
use App\NativeComponents\JoinVerify;
use App\NativeComponents\Locked;
use App\NativeComponents\Login;
use App\NativeComponents\Me;
use App\NativeComponents\NewGroup;
use App\NativeComponents\NewMessage;
use App\NativeComponents\NotFound;
use App\NativeComponents\PostCreate;
use App\NativeComponents\PostShow;
use App\NativeComponents\Profile;
use App\NativeComponents\ResetPassword;
use App\NativeComponents\SeriesBrowse;
use App\NativeComponents\SeriesShow;
use App\NativeComponents\Settings;
use App\NativeComponents\SettingsAppearance;
use App\NativeComponents\SettingsEmail;
use App\NativeComponents\SettingsPassword;
use App\NativeComponents\SettingsProfile;
use App\NativeComponents\SettingsSecurity;
use App\NativeComponents\Watchlist;
use App\NativeComponents\Welcome;
use App\Services\KomaApi;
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

Route::pattern('handle', KomaApi::HANDLE);
Route::pattern('slug', '[A-Za-z0-9-]+');
Route::pattern('number', '[0-9]{1,5}');
Route::pattern('post', '[0-9]{1,12}');
Route::pattern('chat', '[0-9]{1,12}');
Route::pattern('direction', 'followers|following');
// A reset link's token: only ever sent back to the API.
Route::pattern('token', '[A-Za-z0-9_-]{16,128}');

Route::native('/login', Login::class)->middleware('signed-out')->name('login');
Route::native('/locked', Locked::class)->middleware('signed-in')->name('locked');

// Before there is a token: joining, the emailed code, and resetting a password. /reset/{token}
// is the emailed link, which the app can claim as a universal link.
Route::native('/join', Join::class)->middleware('signed-out')->name('join');
Route::native('/join/verify', JoinVerify::class)->middleware('signed-out')->name('join.verify');
Route::native('/forgot', ForgotPassword::class)->middleware('signed-out')->name('forgot');
Route::native('/reset/{token}', ResetPassword::class)->middleware('signed-out')->name('reset');

// The welcome steps: a setup token opens these and nothing else.
Route::native('/welcome', Welcome::class)->middleware('in-setup')->name('welcome');

Route::nativeGroup(AppLayout::class, function () {
    Route::native('/', Home::class)->middleware('unlocked')->name('home');

    Route::native('/series', SeriesBrowse::class)->middleware(['signed-in', 'unlocked'])->name('series.index');
    Route::native('/series/{slug}', SeriesShow::class)->middleware(['signed-in', 'unlocked'])->name('series.show');
    Route::native('/series/{slug}/episodes/{number}', Episode::class)->middleware(['signed-in', 'unlocked'])->name('episodes.show');
    Route::native('/characters/{slug}', CharacterShow::class)->middleware(['signed-in', 'unlocked'])->name('characters.show');
    Route::native('/p/{post}', PostShow::class)->middleware(['signed-in', 'unlocked'])->name('posts.show');
    Route::native('/compose', PostCreate::class)->middleware(['signed-in', 'unlocked'])->name('posts.create');
    Route::native('/messages', Inbox::class)->middleware(['signed-in', 'unlocked'])->name('messages');
    Route::native('/messages/new', NewMessage::class)->middleware(['signed-in', 'unlocked'])->name('messages.new');
    Route::native('/messages/group', NewGroup::class)->middleware(['signed-in', 'unlocked'])->name('messages.group');
    Route::native('/messages/{chat}', Conversation::class)->middleware(['signed-in', 'unlocked'])->name('messages.show');
    Route::native('/messages/{chat}/settings', ConversationSettings::class)->middleware(['signed-in', 'unlocked'])->name('messages.settings');
    Route::native('/me', Me::class)->middleware(['signed-in', 'unlocked'])->name('me');
    Route::native('/me/card', FanCard::class)->middleware(['signed-in', 'unlocked'])->name('card');
    Route::native('/me/settings', Settings::class)->middleware(['signed-in', 'unlocked'])->name('settings');
    Route::native('/me/settings/profile', SettingsProfile::class)->middleware(['signed-in', 'unlocked'])->name('settings.profile');
    Route::native('/me/settings/email', SettingsEmail::class)->middleware(['signed-in', 'unlocked'])->name('settings.email');
    Route::native('/me/settings/password', SettingsPassword::class)->middleware(['signed-in', 'unlocked'])->name('settings.password');
    Route::native('/me/settings/security', SettingsSecurity::class)->middleware(['signed-in', 'unlocked'])->name('settings.security');
    Route::native('/me/settings/appearance', SettingsAppearance::class)->middleware(['signed-in', 'unlocked'])->name('settings.appearance');
    Route::native('/@{handle}', Profile::class)->middleware(['signed-in', 'unlocked'])->name('profile');
    Route::native('/@{handle}/watchlist', Watchlist::class)->middleware(['signed-in', 'unlocked'])->name('watchlist');
    Route::native('/@{handle}/card', FanCard::class)->middleware(['signed-in', 'unlocked'])->name('card.user');
    Route::native('/@{handle}/{direction}', Connections::class)->middleware(['signed-in', 'unlocked'])->name('connections');
});

// Anything else: an old link, or a deep link from a newer app. Registered last.
Route::native('/{missing}', NotFound::class)->where('missing', '.*')->name('missing');
