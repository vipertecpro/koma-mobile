{{-- A fan's name, handle, bio and counts. Needs: $profile; optional $connections (base path for the counts). --}}
@php
    $avatar = \App\Native\Ui::image($profile['avatar_url'] ?? null);
    $name = (string) ($profile['name'] ?? '');
    $followers = \App\Native\Ui::profile($profile['handle'] ?? null, '/followers');
    $following = \App\Native\Ui::profile($profile['handle'] ?? null, '/following');
    $initial = mb_strtoupper(mb_substr($name !== '' ? $name : (string) ($profile['handle'] ?? '?'), 0, 1));
@endphp
@if ($profile)
    <column class="w-full px-4 gap-3">
        <row class="w-full gap-4 items-center">
            @if ($avatar)
                <image :src="$avatar" fit="cover" class="w-[72] h-[72] rounded-full bg-theme-surface-variant" />
            @else
                <column class="w-[72] h-[72] rounded-full bg-theme-primary items-center justify-center">
                    <text font="sans-bold" class="text-[28] text-theme-on-primary">{{ $initial }}</text>
                </column>
            @endif
            <column class="flex-1 gap-1">
                <text font="sans-bold" class="text-xl text-theme-on-background" :max-lines="2">{{ $name }}</text>
                <text class="text-sm text-theme-on-surface-variant">{{ '@'.($profile['handle'] ?? '') }}{{ ! empty($profile['pronouns']) ? ' · '.$profile['pronouns'] : '' }}</text>
            </column>
        </row>
        @if (! empty($profile['bio']))
            <text class="text-base text-theme-on-background">{{ $profile['bio'] }}</text>
        @endif
        <row class="gap-5 items-center">
            <pressable @navigate="$followers" a11y-label="{{ number_format((int) ($profile['followers_count'] ?? 0)) }} followers">
                <row class="gap-1 items-center">
                    <text font="sans-bold" class="text-base text-theme-on-background">{{ number_format((int) ($profile['followers_count'] ?? 0)) }}</text>
                    <text class="text-sm text-theme-on-surface-variant">followers</text>
                </row>
            </pressable>
            <pressable @navigate="$following" a11y-label="{{ number_format((int) ($profile['following_count'] ?? 0)) }} following">
                <row class="gap-1 items-center">
                    <text font="sans-bold" class="text-base text-theme-on-background">{{ number_format((int) ($profile['following_count'] ?? 0)) }}</text>
                    <text class="text-sm text-theme-on-surface-variant">following</text>
                </row>
            </pressable>
            @if (! empty($profile['joined']))
                <text class="text-sm text-theme-on-surface-variant">Joined {{ $profile['joined'] }}</text>
            @endif
        </row>
    </column>
@endif
