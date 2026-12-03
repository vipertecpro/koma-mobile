{{-- Today's featured series: poster, facts, synopsis, and the way in. Needs: $featured. --}}
@php
    $series = $featured['series'] ?? [];
    $path = \App\Native\Ui::path('/series/', $series['slug'] ?? null);
    $score = \App\Native\Ui::score($series['score'] ?? null);
    $facts = implode(' · ', array_filter([
        \App\Native\Ui::format($series['format'] ?? null),
        is_int($series['year'] ?? null) ? (string) $series['year'] : null,
        ! empty($series['episodes_count']) ? \App\Native\Ui::plural('episode', (int) $series['episodes_count']) : null,
        $score ? '★ '.$score : null,
    ]));
@endphp
@if ($path)
    <column class="w-full px-4">
        <column class="w-full p-4 rounded-2xl bg-theme-surface border border-theme-outline gap-4">
            <row class="w-full gap-4 items-start">
                @include('native.partials.poster', ['series' => $series, 'w' => 96, 'h' => 136])
                <column class="flex-1 gap-1">
                    <text font="sans-bold" class="text-xs text-theme-accent">FEATURED TODAY</text>
                    <text font="sans-bold" class="text-xl text-theme-on-surface" :max-lines="3">{{ $series['title'] ?? '' }}</text>
                    @if (! empty($series['title_native']))
                        <text class="text-sm text-theme-on-surface-variant" :max-lines="2">{{ $series['title_native'] }}</text>
                    @endif
                    <text class="text-sm text-theme-on-surface-variant">{{ $facts }}</text>
                </column>
            </row>
            @if (! empty($featured['synopsis']))
                <text class="text-sm text-theme-on-surface" :max-lines="4">{{ $featured['synopsis'] }}</text>
            @endif
            <button label="Open the series" class="w-full" @press="openFeatured" />
        </column>
    </column>
@endif
