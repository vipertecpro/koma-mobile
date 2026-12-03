<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Koma API
    |--------------------------------------------------------------------------
    |
    | Koma's API. The app's screens are PHP running on the phone itself, and
    | they call the API directly: there is no web view and no browser, so CORS
    | never comes into it.
    |
    | "ca" is how the API's TLS certificate is checked: a path to a CA bundle
    | (Herd's local CA while developing), or true for the system's CA store.
    | Checking can't be switched off: an empty or false value means true.
    |
    */

    'api' => [
        'url' => env('KOMA_API_URL', 'https://koma.test'),
        'ca' => env('KOMA_API_CA') ?: true,
        'timeout' => (float) env('KOMA_API_TIMEOUT', 3),
    ],

    /*
    | The website, where fans' profiles live. A fan card's QR code is a profile
    | address on this host; the scanner opens no other. Usually the API's host.
    */

    'web' => [
        'url' => env('KOMA_WEB_URL', env('KOMA_API_URL', 'https://koma.test')),
    ],

];
