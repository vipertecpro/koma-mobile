<?php

/*
|--------------------------------------------------------------------------
| Koma's theme for the native screens
|--------------------------------------------------------------------------
|
| The nativephp/mobile-ui plugin reads this file. Every screen names semantic
| tokens (bg-theme-surface, text-theme-on-surface-variant, ...) instead of raw
| colours, so the whole app follows these two blocks and switches between them
| when the phone switches between light and dark.
|
| The values are Koma's own design tokens, the same ones the web app uses
| (packages/ui/src/tokens.css in the koma repository): ink on paper by day,
| near-black at night, and one sakura accent. Each "on-" colour is the colour
| of text and icons placed on the token before it, and every pair keeps at
| least 4.5:1 contrast (WCAG AA). Check the pair again after changing one.
|
*/

return [

    'theme' => [

        'light' => [
            // The sakura fill behind white text: buttons, the active tab, toggles.
            'primary' => '#d92a62',
            'on-primary' => '#ffffff',

            // Quieter actions, such as a secondary button.
            'secondary' => '#e8e9ed',
            'on-secondary' => '#111318',

            // Cards, sheets and dialogs sit on surface; the page itself is background.
            'surface' => '#ffffff',
            'on-surface' => '#111318',
            'background' => '#f6f6f8',
            'on-background' => '#111318',

            // Text fields, chips and tonal panels, and the muted text on them.
            'surface-variant' => '#f2f3f5',
            'on-surface-variant' => '#555b68',

            // Hairlines: field borders, dividers, card edges.
            'outline' => '#dcdde2',
            'outline-variant' => '#e8e9ed',

            'destructive' => '#d0312d',
            'on-destructive' => '#ffffff',

            'success' => '#1f8a5b',
            'on-success' => '#ffffff',

            // The sakura ink for links, eyebrows and highlights on the page.
            'accent' => '#c8215a',
            'on-accent' => '#ffffff',
        ],

        'dark' => [
            'primary' => '#d92a62',
            'on-primary' => '#ffffff',

            'secondary' => '#22262e',
            'on-secondary' => '#eef0f3',

            'surface' => '#13151a',
            'on-surface' => '#eef0f3',
            'background' => '#0a0b0e',
            'on-background' => '#eef0f3',

            'surface-variant' => '#191c22',
            'on-surface-variant' => '#a4aab5',

            'outline' => '#2a2e37',
            'outline-variant' => '#22262e',

            'destructive' => '#ff6b6b',
            'on-destructive' => '#0a0b0e',

            'success' => '#4cc38a',
            'on-success' => '#0a0b0e',

            'accent' => '#ff6b95',
            'on-accent' => '#0a0b0e',
        ],

        'radius-sm' => 6,
        'radius-md' => 10,
        'radius-lg' => 16,
        'radius-full' => 9999,

        'font-sm' => 14,
        'font-md' => 16,
        'font-lg' => 20,
        'font-xl' => 24,
    ],

    // The system typeface (San Francisco on iOS, Roboto on Android): it follows the fan's text
    // size setting everywhere, and its Japanese fallbacks cover the kana and kanji Koma shows.
    'fonts' => [
        'default' => 'System',
    ],

];
