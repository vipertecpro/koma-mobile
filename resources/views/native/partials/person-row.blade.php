{{-- A fan in a list: avatar, name, handle, bio. Needs: $person. --}}
@php
    $path = \App\Native\Ui::profile($person['handle'] ?? null);
    $avatar = \App\Native\Ui::image($person['avatar_url'] ?? null);
    $name = (string) ($person['name'] ?? '');
@endphp
@if ($path)
    <pressable @navigate="$path" a11y-label="{{ $name }}, @{{ $person['handle'] }}" press-opacity="0.85" class="w-full px-4 py-3">
        <row class="w-full gap-3 items-center">
            @if ($avatar)
                <image :src="$avatar" fit="cover" class="w-[44] h-[44] rounded-full bg-theme-surface-variant" />
            @else
                <column class="w-[44] h-[44] rounded-full bg-theme-secondary items-center justify-center">
                    <text font="sans-bold" class="text-base text-theme-on-secondary">{{ mb_strtoupper(mb_substr($name ?: $person['handle'], 0, 1)) }}</text>
                </column>
            @endif
            <column class="flex-1 gap-1">
                <row class="gap-1 items-center">
                    <text font="sans-semibold" class="text-base text-theme-on-background" :max-lines="1">{{ $name }}</text>
                    @if (! empty($person['verified']))
                        <icon :ios="\App\Native\Ui::sf('verified')" :android="\App\Native\Ui::material('verified')" :size="14" class="text-theme-accent" a11y-label="Verified" />
                    @endif
                </row>
                <text class="text-sm text-theme-on-surface-variant" :max-lines="1">{{ '@'.$person['handle'] }}</text>
                @if (! empty($person['bio']))
                    <text class="text-sm text-theme-on-surface-variant" :max-lines="2">{{ $person['bio'] }}</text>
                @endif
            </column>
        </row>
    </pressable>
@endif
