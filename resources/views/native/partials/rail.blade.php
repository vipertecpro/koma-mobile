{{--
    A titled row of series that scrolls sideways.
    Needs: $title, $items (series, or ['series' => …, 'progress' => n] when $continuing).
--}}
<column class="w-full gap-3">
    <row class="w-full px-4 items-center">
        <text class="text-lg font-bold text-theme-on-background">{{ $title }}</text>
        @isset($kana)
            <text class="text-sm font-bold text-theme-accent ml-2">{{ $kana }}</text>
        @endisset
    </row>
    <scroll-view horizontal :shows-indicators="false" class="w-full">
        <row class="px-4 gap-3 items-start">
            @foreach ($items as $item)
                @if (! empty($continuing))
                    @include('native.partials.series-tile', ['series' => $item['series'], 'progress' => (int) $item['progress']])
                @else
                    @include('native.partials.series-tile', ['series' => $item])
                @endif
            @endforeach
        </row>
    </scroll-view>
</column>
