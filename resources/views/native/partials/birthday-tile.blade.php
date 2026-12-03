{{-- A character born today, in the お誕生日 rail. Needs: $character. --}}
@php
    $path = \App\Native\Ui::path('/characters/', $character['slug'] ?? null);
@endphp
@if ($path)
    <pressable @navigate="$path" a11y-label="{{ $character['name'] ?? '' }}, born today" press-opacity="0.85" class="w-[104]">
        <column class="w-[104] gap-2">
            @include('native.partials.portrait', ['character' => $character, 'w' => 104, 'h' => 130, 'colour' => $character['series']['theme_colour'] ?? null])
            <text font="sans-semibold" class="text-sm text-theme-on-background" :max-lines="2">{{ $character['name'] ?? '' }}</text>
        </column>
    </pressable>
@endif
