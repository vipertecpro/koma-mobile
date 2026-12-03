{{--
    One episode in a series' list: number, title, when it aired, and the fan's state with it.
    Needs: $slug, $episode, $seen (bool), $shielded (bool).
--}}
@php
    $number = (int) ($episode['number'] ?? 0);
    $path = \App\Native\Ui::path('/series/', $slug);
    $meta = implode(' · ', array_filter([$episode['aired'] ?? 'Not aired yet', ! empty($episode['duration_minutes']) ? $episode['duration_minutes'].' min' : null]));
    $state = $seen ? 'watched' : ($shielded ? 'spoilers shielded' : null);
@endphp
@if ($path && $number > 0)
    <pressable @navigate="$path . '/episodes/' . $number" a11y-label="Episode {{ $number }}, {{ $episode['title'] ?? '' }}, {{ $meta }}{{ $state ? ', '.$state : '' }}" press-opacity="0.85" class="w-full px-4 py-3">
        <row class="w-full gap-3 items-center">
            <text font="mono" class="w-[32] text-base {{ $seen ? 'text-theme-accent' : 'text-theme-muted' }}">{{ str_pad((string) $number, 2, '0', STR_PAD_LEFT) }}</text>
            <column class="flex-1 gap-1">
                <text class="text-base text-theme-on-background" :max-lines="2">{{ $episode['title'] ?? 'Episode '.$number }}</text>
                <text class="text-xs text-theme-muted">{{ $meta }}</text>
            </column>
            @if ($seen)
                <icon :ios="\App\Native\Ui::sf('check')" :android="\App\Native\Ui::material('check')" :size="18" class="text-theme-accent" />
            @elseif ($shielded)
                <row class="gap-1 items-center px-2 py-1 rounded-full bg-theme-surface-variant">
                    <icon :ios="\App\Native\Ui::sf('shield')" :android="\App\Native\Ui::material('shield')" :size="12" class="text-theme-on-surface-variant" />
                    <text class="text-xs text-theme-on-surface-variant">Shielded</text>
                </row>
            @else
                <icon :ios="\App\Native\Ui::sf('chevron_right')" :android="\App\Native\Ui::material('chevron_right')" :size="16" class="text-theme-muted" />
            @endif
        </row>
    </pressable>
@endif
