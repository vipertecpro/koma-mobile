{{-- One series in a long list: poster, title, native title, facts. Needs: $series. --}}
@php
    $path = \App\Native\Ui::path('/series/', $series['slug'] ?? null);
    $score = \App\Native\Ui::score($series['score'] ?? null);
    $facts = trim(\App\Native\Ui::facts($series).($score ? ' · ★ '.$score : ''), ' ·');
    $airing = ($series['status'] ?? null) === 'airing';
@endphp
@if ($path)
    <pressable @navigate="$path" a11y-label="{{ $series['title'] ?? '' }}{{ $airing ? ', airing' : '' }}, {{ $facts }}" press-opacity="0.85" class="w-full px-4 py-2">
        <row class="w-full gap-3 items-center">
            @include('native.partials.poster', ['series' => $series, 'w' => 60, 'h' => 86])
            <column class="flex-1 gap-1">
                <text font="sans-semibold" class="text-base text-theme-on-background" :max-lines="2">{{ $series['title'] ?? '' }}</text>
                @if (! empty($series['title_native']))
                    <text class="text-sm text-theme-on-surface-variant" :max-lines="1">{{ $series['title_native'] }}</text>
                @endif
                <row class="gap-2 items-center">
                    @if ($airing)
                        <text font="sans-bold" class="text-xs text-theme-accent">AIRING</text>
                    @endif
                    <text class="text-xs text-theme-on-surface-variant" :max-lines="1">{{ $facts }}</text>
                </row>
            </column>
            <icon :ios="\App\Native\Ui::sf('chevron_right')" :android="\App\Native\Ui::material('chevron_right')" :size="18" class="text-theme-on-surface-variant" />
        </row>
    </pressable>
@endif
