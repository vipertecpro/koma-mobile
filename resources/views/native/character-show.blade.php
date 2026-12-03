{{-- A character: who they are, the fan's bonds with them, where they appear, and with whom. --}}
@php
    use App\Native\Ui;
    $summary = is_string($character['summary'] ?? null) && $character['summary'] !== '' ? ucfirst($character['summary']) : null;
    $birthday = is_array($bonds['birthday'] ?? null) ? $bonds['birthday'] : null;
    $wishes = is_array($bonds['wishes'] ?? null) ? $bonds['wishes'] : null;
    $first = Ui::firstName($character['name'] ?? '');
    $voices = array_values(array_filter($character['voices'] ?? [], 'is_string'));
    $bio = is_string($character['biography'] ?? null) ? trim($character['biography']) : '';
    $colour = $appearances[0]['theme_colour'] ?? null;
@endphp
<refreshable @refresh="refresh" class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @else
        <column class="w-full pb-10 gap-6">
            <column class="w-full px-4 pt-6 pb-5 bg-theme-series-soft">
                <row class="w-full gap-4 items-end">
                    @include('native.partials.portrait', ['character' => $character, 'w' => 112, 'h' => 140, 'colour' => $colour])
                    <column class="flex-1 gap-1">
                        @if (! empty($appearances[0]['title']))
                            <text font="sans-bold" class="text-xs text-theme-accent" :max-lines="1">{{ mb_strtoupper($appearances[0]['title']) }}</text>
                        @endif
                        <text font="sans-bold" class="text-2xl text-theme-on-background" :max-lines="3">{{ $character['name'] ?? '' }}</text>
                        @if (! empty($character['name_native']))
                            <text font="jp" class="text-base text-theme-accent" :max-lines="2">{{ $character['name_native'] }}</text>
                        @endif
                        @if ($summary)
                            <text class="text-sm text-theme-on-surface-variant" :max-lines="3">{{ $summary }}</text>
                        @endif
                    </column>
                </row>
            </column>

            {{-- Bonds --}}
            <column class="w-full px-4 gap-3">
                @if ($birthday && ! empty($birthday['today']))
                    <column class="w-full p-4 rounded-2xl bg-theme-surface border border-theme-outline gap-2">
                        <row class="gap-2 items-center">
                            <icon :ios="Ui::sf('cake')" :android="Ui::material('cake')" :size="20" class="text-theme-accent" />
                            <text font="sans-bold" class="flex-1 text-base text-theme-on-surface">It's {{ $first }}'s birthday today</text>
                        </row>
                        @if ($wishes)
                            <text class="text-sm text-theme-on-surface-variant">{{ Ui::plural('fan', (int) ($wishes['count'] ?? 0)) }} {{ (int) ($wishes['count'] ?? 0) === 1 ? 'has' : 'have' }} wished {{ $first }} a happy birthday.</text>
                            @if (! empty($wishes['mine']))
                                <text class="text-sm text-theme-on-surface-variant">You wished {{ $first }} a happy birthday this year.</text>
                            @else
                                <button label="お誕生日おめでとう!" icon="favorite" class="w-full" :disabled="$busy" @press="wish" />
                            @endif
                        @endif
                    </column>
                @endif

                @if (! empty($bonds['is_oshi']))
                    <column class="w-full p-4 rounded-2xl bg-theme-surface border border-theme-outline gap-2">
                        <text font="sans-bold" class="text-base text-theme-on-surface">{{ $first }} is your 推し</text>
                        <text class="text-sm text-theme-on-surface-variant">{{ ! empty($bonds['oshi_since']) ? 'Since '.$bonds['oshi_since'].'. ' : '' }}Your phone reminds you on their birthday.</text>
                        <button label="Let go" variant="ghost" size="sm" class="self-start" :disabled="$busy" @press="releaseOshi" />
                    </column>
                @else
                    <button label="Make {{ $first }} your 推し" icon="favorite" class="w-full" :disabled="$busy" @press="chooseOshi" />
                @endif
                <text class="text-sm text-theme-muted">{{ (int) ($bonds['oshi_count'] ?? 0) === 0 ? 'Nobody holds '.$first.' as their 推し yet.' : Ui::plural('fan', (int) $bonds['oshi_count']).' '.((int) $bonds['oshi_count'] === 1 ? 'holds' : 'hold').' '.$first.' as their 推し.' }}</text>
            </column>

            {{-- Facts --}}
            <column class="w-full px-4 gap-2">
                <text font="sans-bold" class="text-xs text-theme-muted">ABOUT</text>
                @foreach (array_filter([
                    'Birthday' => $birthday ? ($birthday['label'] ?? '').(! empty($birthday['today']) ? ' · today' : (isset($birthday['days_until']) ? ' · in '.Ui::plural('day', (int) $birthday['days_until']) : '')) : null,
                    'Gender' => $character['gender'] ?? null,
                    'Affiliation' => $character['affiliation'] ?? null,
                    'Voiced by' => $voices ? implode(', ', $voices) : null,
                ]) as $label => $value)
                    <row class="w-full py-1">
                        <text class="w-[104] text-sm text-theme-muted">{{ $label }}</text>
                        <text class="flex-1 text-sm text-theme-on-background">{{ $value }}</text>
                    </row>
                @endforeach
            </column>

            @if ($bio !== '')
                <column class="w-full px-4 gap-2">
                    <text font="sans-bold" class="text-xs text-theme-muted">BIOGRAPHY</text>
                    @if ($bioOpen)
                        <text class="text-base text-theme-on-background" select-text>{{ $bio }}</text>
                    @else
                        <text class="text-base text-theme-on-background" :max-lines="6">{{ $bio }}</text>
                    @endif
                    @if (mb_strlen($bio) > 320)
                        <button :label="$bioOpen ? 'Show less' : 'Read more'" variant="ghost" size="sm" @press="toggleBio" />
                    @endif
                    @if (! empty($character['biography_url']))
                        <text class="text-xs text-theme-muted">From Wikipedia, CC BY-SA 4.0.</text>
                    @endif
                </column>
            @endif

            @if ($appearances)
                <column class="w-full gap-1">
                    @include('native.partials.section-head', ['title' => 'Appears in'])
                    @foreach ($appearances as $series)
                        @include('native.partials.series-row', ['series' => $series])
                    @endforeach
                </column>
            @endif

            @if ($costars)
                <column class="w-full gap-3">
                    @include('native.partials.section-head', ['title' => 'Alongside'])
                    <scroll-view horizontal :shows-indicators="false" class="w-full">
                        <row class="px-4 gap-3 items-start">
                            @foreach ($costars as $costar)
                                @include('native.partials.character-tile', ['character' => $costar, 'colour' => $colour])
                            @endforeach
                        </row>
                    </scroll-view>
                </column>
            @endif
        </column>
    @endif
</refreshable>
