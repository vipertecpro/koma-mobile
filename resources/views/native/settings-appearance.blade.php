{{-- Appearance: the app follows the phone. --}}
<scroll-view class="w-full h-full bg-theme-background">
    <column class="w-full p-4 gap-4">
        @include('native.partials.notice', ['icon' => 'visibility', 'title' => 'Follows your phone', 'text' => 'Koma is light or dark as your phone is. Change it in your phone’s Display settings.'])
        @include('native.partials.notice', ['icon' => 'accessibility', 'title' => 'Motion', 'text' => 'The app adds no animations of its own, and the ones your phone draws follow its Reduce Motion setting. Text follows your phone’s text size.'])
    </column>
</scroll-view>
