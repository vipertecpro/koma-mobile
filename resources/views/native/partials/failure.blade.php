{{--
    What a screen shows instead of its content when load() failed: offline, gone, or signed out.
    Needs: $failure from App\Native\Screen.
--}}
<column class="w-full p-4 pt-8">
    @switch($failure['kind'])
        @case('missing')
            @include('native.partials.notice', ['icon' => 'search_off', 'title' => 'Not found', 'text' => $failure['message'], 'action' => 'Go back', 'press' => 'back', 'variant' => 'secondary'])
            @break
        @case('signed_out')
            @include('native.partials.notice', ['icon' => 'lock', 'title' => 'Signed out', 'text' => $failure['message'], 'action' => 'Sign in', 'press' => 'signInAgain'])
            @break
        @default
            @include('native.partials.notice', ['icon' => 'wifi_off', 'title' => "Can't reach Koma", 'text' => $failure['message'], 'action' => 'Try again', 'press' => 'retry'])
    @endswitch
</column>
