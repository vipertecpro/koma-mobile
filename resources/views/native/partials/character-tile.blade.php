{{-- A character in a cast rail. Needs: $character; optional $colour (the series colour). --}}
@php
    $path = \App\Native\Ui::path('/characters/', $character['slug'] ?? null);
    $role = $character['role'] ?? ($character['series']['title'] ?? null);
@endphp
@if ($path)
    <pressable @navigate="$path" a11y-label="{{ $character['name'] ?? '' }}{{ $role ? ', '.$role : '' }}" press-opacity="0.85" class="w-[104]">
        <column class="w-[104] gap-2">
            @include('native.partials.portrait', ['character' => $character, 'w' => 104, 'h' => 130, 'colour' => $colour ?? null])
            <column class="w-full gap-1">
                <text font="sans-semibold" class="text-sm text-theme-on-background" :max-lines="2">{{ $character['name'] ?? '' }}</text>
                @if (is_string($role) && $role !== '')
                    <text class="text-xs text-theme-muted" :max-lines="1">{{ ucfirst($role) }}</text>
                @endif
            </column>
        </column>
    </pressable>
@endif
