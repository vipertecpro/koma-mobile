{{--
    One series in a rail: poster, title, and either its facts or how far the fan has got.
    Needs: $series; optional $progress (episodes watched).
--}}
@php
    $path = \App\Native\Ui::path('/series/', $series['slug'] ?? null);
    $episodes = max((int) ($series['episodes_count'] ?? 0), 1);
    $continuing = isset($progress);
    $score = \App\Native\Ui::score($series['score'] ?? null);
    $line = $continuing
        ? 'EP '.$progress.' / '.($series['episodes_count'] ?? '?')
        : trim(\App\Native\Ui::facts($series).($score ? ' · ★ '.$score : ''), ' ·');
    $label = ($series['title'] ?? '').', '.($continuing ? $progress.' of '.($series['episodes_count'] ?? '?').' episodes watched' : $line);
@endphp
@if ($path)
    <pressable @navigate="$path" a11y-label="{{ $label }}" press-opacity="0.85" class="w-[124]">
        <column class="w-[124] gap-2">
            @include('native.partials.poster', ['series' => $series, 'w' => 124, 'h' => 176])
            @if ($continuing)
                <progress-bar :value="min($progress / $episodes, 1)" />
            @endif
            <column class="w-full gap-1">
                <text font="sans-semibold" class="text-sm text-theme-on-background" :max-lines="2">{{ $series['title'] ?? '' }}</text>
                <text class="text-xs text-theme-on-surface-variant" :max-lines="1">{{ $line }}</text>
            </column>
        </column>
    </pressable>
@endif
