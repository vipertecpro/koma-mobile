<?php

use App\Native\Brand;

/*
|--------------------------------------------------------------------------
| Koma's theme for the native screens
|--------------------------------------------------------------------------
|
| Built from Koma's brand (resources/brand/tokens.json, copied from the koma
| repository's design/tokens.json by `php artisan koma:brand`), so the app and
| the website share one palette. App\Native\Brand maps each brand token onto a
| NativePHP theme token (bg -> background, accent-fill -> primary, ...); edit
| the brand in koma, never the colours here. Screens name semantic tokens
| (bg-theme-surface, text-theme-muted, ...) and follow the phone between light
| and dark.
|
*/

return [

    'theme' => Brand::theme(),

    // Koma's typefaces, from the brand's nativeFonts (font-sans: Geist, font-mono: Geist Mono,
    // font-jp: Zen Kaku Gothic New, font-mincho: Shippori Mincho), bundled from Google Fonts by
    // `php artisan native:font`. A font file holds one weight and iOS won't fake a bold, so bold
    // and semibold text name their own files (font="sans-bold") instead of a font-bold class.
    // Kana and kanji the Latin fonts lack fall back to the system's Japanese fonts.
    'fonts' => [
        'default' => 'Geist-Regular',
        'sans' => 'Geist-Regular',
        'sans-semibold' => 'Geist-SemiBold',
        'sans-bold' => 'Geist-Bold',
        'mono' => 'GeistMono-Regular',
        'jp' => 'ZenKakuGothicNew-Regular',
        'mincho' => 'ShipporiMincho-Regular',
    ],

];
