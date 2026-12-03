{{-- Home: greeting, 推し, featured, rails. Guests get the welcome; offline gets one notice. --}}
<refreshable @refresh="refresh" class="w-full h-full bg-theme-background">
    <column class="w-full pt-2 pb-8 gap-6">
        @if (! $api['online'])
            @php
                $reasons = [
                    'unreachable' => 'No answer from the server. It may be down, or this device may not be able to reach it.',
                    'http_error' => 'The server answered with HTTP '.($api['status'] ?? '?').'.',
                    'bad_payload' => "The server answered, but not with Koma's API details.",
                    'ca_missing' => 'The CA bundle set in KOMA_API_CA is not on this device.',
                    'busy' => 'Too many tries from this device. Wait a minute, then check again.',
                ];
            @endphp
            <column class="w-full px-4 pt-6">
                @include('native.partials.notice', [
                    'icon' => 'wifi_off',
                    'title' => "Can't reach Koma",
                    'text' => $reasons[$api['reason']] ?? $reasons['unreachable'],
                    'facts' => 'Server '.$api['url'],
                    'action' => 'Check again',
                    'press' => 'refresh',
                ])
            </column>
        @elseif ($signedIn)
            <column class="w-full px-4 gap-1">
                <text font="sans-bold" class="text-sm text-theme-accent">おかえり · Welcome back</text>
                @if ($me)
                    <text font="sans-bold" class="text-[28] text-theme-on-background">{{ \App\Native\Ui::firstName($me['name'] ?? '') }}</text>
                @endif
            </column>

            @if ($discover === null)
                <column class="w-full px-4">
                    @include('native.partials.notice', [
                        'icon' => 'explore',
                        'title' => "Your shelves didn't load",
                        'text' => "The server answered, but not with today's series. It may be busy.",
                        'action' => 'Try again',
                        'press' => 'refresh',
                        'variant' => 'secondary',
                    ])
                </column>
            @else
                @if (is_array($discover['oshi'] ?? null))
                    @include('native.partials.oshi', ['oshi' => $discover['oshi']])
                @endif

                @if (is_array($discover['featured'] ?? null))
                    @include('native.partials.spotlight', ['featured' => $discover['featured']])
                @endif

                @if (! empty($discover['continuing']))
                    @include('native.partials.rail', ['title' => 'Continue watching', 'items' => $discover['continuing'], 'continuing' => true])
                @else
                    <column class="w-full px-4">
                        @include('native.partials.notice', [
                            'icon' => 'bookmark',
                            'title' => 'Your watchlist is empty',
                            'text' => "Add what you're watching and Koma keeps your place, episode by episode.",
                            'action' => 'Find a series',
                            'press' => 'browse',
                        ])
                    </column>
                @endif

                @if (! empty($discover['born_today']))
                    <column class="w-full gap-3">
                        <row class="w-full px-4 items-center gap-2">
                            <text font="sans-bold" class="text-lg text-theme-on-background">Born today</text>
                            <text font="sans-bold" class="text-sm text-theme-accent">お誕生日</text>
                        </row>
                        <scroll-view horizontal :shows-indicators="false" class="w-full">
                            <row class="px-4 gap-3 items-start">
                                @foreach ($discover['born_today'] as $character)
                                    @include('native.partials.birthday-tile', ['character' => $character])
                                @endforeach
                            </row>
                        </scroll-view>
                    </column>
                @endif

                @if (! empty($discover['airing']))
                    @include('native.partials.rail', ['title' => 'Airing now', 'items' => $discover['airing']])
                @endif
                @if (! empty($discover['popular']))
                    @include('native.partials.rail', ['title' => 'Popular on Koma', 'items' => $discover['popular']])
                @endif
                @if (! empty($discover['top_rated']))
                    @include('native.partials.rail', ['title' => 'Highest rated', 'items' => $discover['top_rated']])
                @endif
            @endif
        @else
            <column class="w-full px-6 pt-6 gap-4">
                <text font="sans-bold" class="text-sm text-theme-accent">FOR ANIME FANS</text>
                <text font="sans-bold" class="text-[30] text-theme-on-background">Every series you love, one panel at a time.</text>
                <text class="text-base text-theme-on-surface-variant">Koma keeps your place in every series, episode by episode, and keeps spoilers away until you've caught up.</text>
                <button label="Sign in" size="lg" class="w-full" @press="signIn" />
                <text class="text-sm text-theme-on-surface-variant">New to Koma? Join on the web first, then sign in here.</text>
            </column>
        @endif

        @if ($api['online'])
            <row class="w-full px-4 pt-2 items-center gap-3">
                <column class="w-[8] h-[8] rounded-full bg-theme-success" />
                <column class="flex-1">
                    <text font="sans-semibold" class="text-sm text-theme-on-background">Connected</text>
                    <text class="text-xs text-theme-on-surface-variant" :max-lines="2">{{ implode(' · ', array_filter([parse_url($api['url'], PHP_URL_HOST) ?: $api['url'], trim('API '.$api['api'].' '.$api['version']) === 'API' ? null : trim('API '.$api['api'].' '.$api['version']), $api['laravelRust'] !== '' ? 'Laravel for Rust '.$api['laravelRust'] : null])) }}</text>
                </column>
                <button label="Check again" variant="ghost" size="sm" @press="refresh" />
            </row>
        @endif
    </column>
</refreshable>
