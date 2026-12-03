{{--
    A series' key art at a fixed size, or its title on its own colour when there is none.
    Needs: $series, $w, $h (points). Decorative: the tile around it carries the label.
--}}
@php
    $src = \App\Native\Ui::image($series['cover_url'] ?? null);
    $colour = \App\Native\Ui::colour($series['theme_colour'] ?? null) ?? '#2a2e37';
@endphp
@if ($src)
    <image :src="$src" fit="cover" class="w-[{{ $w }}] h-[{{ $h }}] rounded-xl bg-theme-surface-variant" />
@else
    <column class="w-[{{ $w }}] h-[{{ $h }}] rounded-xl p-2 justify-end bg-[{{ $colour }}]">
        <text font="sans-bold" class="text-sm text-white" :max-lines="3">{{ $series['title_native'] ?? $series['title'] ?? '' }}</text>
    </column>
@endif
