{{-- A character born today, in the お誕生日 rail. Needs: $character. --}}
@php
    $path = \App\Native\Ui::path('/characters/', $character['slug'] ?? null);
    $portrait = \App\Native\Ui::image($character['image_url'] ?? null);
    $colour = \App\Native\Ui::colour($character['series']['theme_colour'] ?? null) ?? '#2a2e37';
@endphp
@if ($path)
    <pressable @navigate="$path" a11y-label="{{ $character['name'] ?? '' }}, born today" press-opacity="0.85" class="w-[104]">
        <column class="w-[104] gap-2">
            @if ($portrait)
                <image :src="$portrait" fit="cover" class="w-[104] h-[130] rounded-xl bg-theme-surface-variant" />
            @else
                <column class="w-[104] h-[130] rounded-xl bg-[{{ $colour }}] items-center justify-center p-2">
                    <text font="sans-bold" class="text-base text-white text-center" :max-lines="3">{{ $character['name_native'] ?? $character['name'] ?? '' }}</text>
                </column>
            @endif
            <text font="sans-semibold" class="text-sm text-theme-on-background" :max-lines="2">{{ $character['name'] ?? '' }}</text>
        </column>
    </pressable>
@endif
