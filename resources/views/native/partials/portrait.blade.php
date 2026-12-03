{{--
    A character's portrait at a fixed size, over their name on the series colour, so a broken
    picture still leaves a card. Needs: $character, $w, $h; optional $colour.
--}}
@php
    $src = \App\Native\Ui::image($character['image_url'] ?? null);
    $tint = \App\Native\Ui::colour($colour ?? null) ?? '#2a2e37';
@endphp
<stack class="w-[{{ $w }}] h-[{{ $h }}] rounded-xl">
    <column class="w-[{{ $w }}] h-[{{ $h }}] rounded-xl bg-[{{ $tint }}] items-center justify-center p-2">
        <text font="sans-bold" class="text-base text-white text-center" :max-lines="3">{{ $character['name_native'] ?? $character['name'] ?? '' }}</text>
    </column>
    @if ($src)
        <image :src="$src" fit="cover" class="w-[{{ $w }}] h-[{{ $h }}] rounded-xl" />
    @endif
</stack>
