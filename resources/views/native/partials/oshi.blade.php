{{-- The fan's 推し: portrait, name, series, and the days to their birthday. Needs: $oshi. --}}
@php
    $character = $oshi['character'] ?? [];
    $birthday = is_array($oshi['birthday'] ?? null) ? $oshi['birthday'] : null;
    $path = \App\Native\Ui::path('/characters/', $character['slug'] ?? null);
    $portrait = \App\Native\Ui::image($character['image_url'] ?? null);
    $colour = \App\Native\Ui::colour($character['series']['theme_colour'] ?? null) ?? '#d92a62';
    $first = \App\Native\Ui::firstName($character['name'] ?? '');
    $days = (int) ($birthday['days_until'] ?? 0);
    $line = $birthday === null ? null : (! empty($birthday['today'])
        ? 'お誕生日おめでとう! '.(! empty($oshi['wished']) ? 'You wished them well.' : 'Tap to wish them well.')
        : $days.' '.($days === 1 ? 'day' : 'days').' to '.$first.'’s birthday');
@endphp
@if ($path)
    <pressable @navigate="$path" a11y-label="Your 推し, {{ $character['name'] ?? '' }}" press-opacity="0.85" class="w-full px-4">
        <row class="w-full p-3 rounded-2xl bg-theme-surface border border-theme-outline gap-3 items-center">
            @if ($portrait)
                <image :src="$portrait" fit="cover" class="w-[64] h-[80] rounded-xl bg-theme-surface-variant" />
            @else
                <column class="w-[64] h-[80] rounded-xl bg-[{{ $colour }}] items-center justify-center">
                    <text font="sans-bold" class="text-2xl text-white">推</text>
                </column>
            @endif
            <column class="flex-1 gap-1">
                <text font="sans-bold" class="text-xs text-theme-accent">YOUR 推し</text>
                <text font="sans-bold" class="text-base text-theme-on-surface" :max-lines="1">{{ $character['name'] ?? '' }}</text>
                @if (! empty($character['series']['title']))
                    <text class="text-sm text-theme-on-surface-variant" :max-lines="1">{{ $character['series']['title'] }}</text>
                @endif
                @if ($line)
                    <text font="sans-semibold" class="text-sm text-theme-on-surface">{{ $line }}</text>
                @endif
            </column>
            <icon :ios="\App\Native\Ui::sf('chevron_right')" :android="\App\Native\Ui::material('chevron_right')" :size="20" class="text-theme-on-surface-variant" />
        </row>
    </pressable>
@endif
