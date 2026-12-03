{{-- A path the app has no screen for. --}}
<column class="w-full h-full p-4 pt-8 bg-theme-background">
    @include('native.partials.notice', [
        'icon' => 'search_off',
        'title' => 'Not in this app',
        'text' => "This link points somewhere the app doesn't have. If it's new, an update may add it.",
        'action' => 'Go to Home',
        'press' => 'home',
    ])
</column>
