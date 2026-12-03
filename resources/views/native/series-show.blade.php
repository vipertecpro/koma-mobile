{{-- A series in its own colour: hero, watchlist, story, cast, episodes, pilgrimage, details. --}}
@php
    use App\Native\Ui;
    $status = ['airing' => 'Airing now', 'finished' => 'Finished', 'upcoming' => 'Upcoming'][$series['status'] ?? ''] ?? null;
    $season = trim(($series['season'] ?? '').' '.($series['year'] ?? ''));
    $minutes = $episodes[0]['duration_minutes'] ?? null;
    $score = isset($series['score']) && is_numeric($series['score']) ? number_format((float) $series['score'], 2) : null;
@endphp
<refreshable @refresh="refresh" class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @else
        <column class="w-full pb-10 gap-6">
            {{-- Hero, on a wash of the series colour --}}
            <column class="w-full px-4 pt-6 pb-5 gap-4 bg-theme-series-soft">
                <row class="w-full gap-4 items-end">
                    @include('native.partials.poster', ['series' => $series, 'w' => 112, 'h' => 160])
                    <column class="flex-1 gap-1">
                        <text font="sans-bold" class="text-xs text-theme-accent" :max-lines="2">{{ mb_strtoupper(implode(' · ', array_filter([Ui::format($series['format'] ?? null), $season ?: null, $series['studio'] ?? null]))) }}</text>
                        <text font="sans-bold" class="text-2xl text-theme-on-background" :max-lines="3">{{ $series['title'] ?? '' }}</text>
                        @if (! empty($series['title_romaji']) && $series['title_romaji'] !== ($series['title'] ?? null))
                            <text class="text-sm text-theme-on-surface-variant" :max-lines="2">{{ $series['title_romaji'] }}</text>
                        @endif
                        @if (! empty($series['title_native']))
                            <text font="jp" class="text-base text-theme-accent" :max-lines="2">{{ $series['title_native'] }}</text>
                        @endif
                    </column>
                </row>
            </column>

            <column class="w-full px-4 gap-3">
                <row class="w-full gap-2 flex-wrap">
                    @if ($status)
                        <row class="px-3 py-1 rounded-full {{ ($series['status'] ?? null) === 'airing' ? 'bg-theme-success-soft' : 'bg-theme-surface-variant' }}">
                            <text class="text-xs {{ ($series['status'] ?? null) === 'airing' ? 'text-theme-success' : 'text-theme-on-surface-variant' }}">{{ $status }}</text>
                        </row>
                    @endif
                    @if ($score)
                        <row class="px-3 py-1 rounded-full bg-theme-surface-variant gap-1 items-center" a11y-label="Scored {{ $score }} out of 10">
                            <icon :ios="Ui::sf('star')" :android="Ui::material('star')" :size="11" class="text-theme-warning" />
                            <text class="text-xs text-theme-on-surface-variant">{{ $score }}</text>
                        </row>
                    @endif
                    @foreach ($series['genres'] ?? [] as $genre)
                        <row class="px-3 py-1 rounded-full bg-theme-surface-variant">
                            <text class="text-xs text-theme-on-surface-variant">{{ $genre }}</text>
                        </row>
                    @endforeach
                </row>
                <text class="text-sm text-theme-on-surface-variant">{{ Ui::plural('fan', (int) ($series['watchers_count'] ?? 0)) }} {{ (int) ($series['watchers_count'] ?? 0) === 1 ? 'has' : 'have' }} it on their watchlist</text>

                {{-- Watchlist --}}
                @if ($entry === null)
                    <row class="w-full gap-2">
                        <button label="Add to watchlist" icon="add" class="flex-1" :disabled="$saving" @press="add" />
                        <button label="Plan to watch" icon="bookmark" variant="secondary" class="flex-1" :disabled="$saving" @press="plan" />
                    </row>
                @else
                    <column class="w-full p-4 rounded-2xl bg-theme-surface border border-theme-outline gap-3" a11y-label="Your watchlist">
                        <row class="w-full gap-2 flex-wrap">
                            @foreach ($statuses as $index => $label)
                                <chip :label="$label" :selected="$statusIndex === $index" @change="chooseStatus({{ (int) $index }})" />
                            @endforeach
                        </row>
                        <row class="w-full items-center gap-2">
                            <button label="−" variant="secondary" size="sm" a11y-label="One episode less" :disabled="$saving || $entry['progress'] <= 0" @press="episodeLess" />
                            <text class="flex-1 text-center text-base text-theme-on-surface">Episode {{ $entry['progress'] }} of {{ $series['episodes_count'] ?? $total }}</text>
                            <button label="+" variant="secondary" size="sm" a11y-label="One episode more" :disabled="$saving || $entry['progress'] >= $total" @press="episodeMore" />
                        </row>
                        <progress-bar :value="$total > 0 ? min($entry['progress'] / $total, 1) : 0" a11y-label="{{ $entry['progress'] }} of {{ $total }} episodes watched" />
                        <button :label="$entry['score'] ? 'Your score: '.$entry['score'].' / 10' : 'Give it a score'" icon="star" variant="ghost" size="sm" :disabled="$saving" @press="openScore" />
                    </column>
                @endif
            </column>

            {{-- Story --}}
            @if ($synopsis)
                <column class="w-full px-4 gap-2">
                    <text font="sans-bold" class="text-xs text-theme-muted">STORY</text>
                    @if ($storyOpen)
                        <text class="text-base text-theme-on-background" select-text>{{ $synopsis }}</text>
                    @else
                        <text class="text-base text-theme-on-background" :max-lines="6">{{ $synopsis }}</text>
                    @endif
                    @if (mb_strlen($synopsis) > 320)
                        <button :label="$storyOpen ? 'Show less' : 'Read more'" variant="ghost" size="sm" @press="toggleStory" />
                    @endif
                    @if ($synopsisUrl)
                        <text class="text-xs text-theme-muted">From Wikipedia, CC BY-SA 4.0.</text>
                    @endif
                </column>
            @endif

            {{-- Cast --}}
            @if ($cast)
                <column class="w-full gap-3">
                    @include('native.partials.section-head', ['title' => 'Characters', 'aside' => count($cast).' from Wikidata'])
                    <scroll-view horizontal :shows-indicators="false" class="w-full">
                        <row class="px-4 gap-3 items-start">
                            @foreach ($cast as $character)
                                @include('native.partials.character-tile', ['character' => $character, 'colour' => $series['theme_colour'] ?? null])
                            @endforeach
                        </row>
                    </scroll-view>
                </column>
            @endif

            {{-- Episodes --}}
            <column class="w-full gap-2">
                @include('native.partials.section-head', $entry ? ['title' => 'Episodes', 'aside' => $watched.' of '.count($episodes).' watched'] : ['title' => 'Episodes'])
                @if ($episodes)
                    <column class="w-full">
                        @foreach ($shown as $episode)
                            @php $n = (int) ($episode['number'] ?? 0); $seen = $n <= $watched; @endphp
                            @include('native.partials.episode-row', ['slug' => $slug, 'episode' => $episode, 'seen' => $seen, 'shielded' => ! $seen && in_array($n, $covered, true)])
                            <divider class="ml-16" />
                        @endforeach
                    </column>
                    @if (count($episodes) > count($shown))
                        <column class="w-full px-4">
                            <button label="Show all {{ count($episodes) }} episodes" variant="secondary" class="w-full" @press="showAllEpisodes" />
                        </column>
                    @endif
                @else
                    <text class="px-4 text-sm text-theme-muted">No episodes listed yet.</text>
                @endif
            </column>

            {{-- 聖地巡礼 --}}
            @if ($pilgrimage)
                <column class="w-full gap-2">
                    @include('native.partials.section-head', ['title' => 'Pilgrimage', 'aside' => '聖地巡礼'])
                    <text class="px-4 text-sm text-theme-on-surface-variant">Real places fans travel to. Stamp one when you're there: your phone measures the distance, and Koma never learns where you are.</text>
                    <column class="w-full">
                        @foreach ($pilgrimage as $place)
                            @php
                                $id = (int) ($place['id'] ?? 0);
                                $near = $place['metres'] !== null && $place['metres'] <= \App\NativeComponents\SeriesShow::STAMP_RANGE;
                                $pilgrims = (int) ($place['stamps_count'] ?? 0);
                            @endphp
                            <row class="w-full px-4 py-3 gap-3 items-center">
                                @if (! empty($place['stamped']))
                                    <column class="w-[40] h-[40] rounded-md border-2 border-theme-shu items-center justify-center" a11y-label="Stamped">
                                        <text font="mincho" class="text-xs text-theme-shu" :max-lines="2">{{ mb_substr($place['name_native'] ?? $place['name'] ?? '', 0, 4) }}</text>
                                    </column>
                                @else
                                    <column class="w-[40] h-[40] rounded-md bg-theme-surface-variant items-center justify-center">
                                        <icon :ios="Ui::sf('place')" :android="Ui::material('place')" :size="18" class="text-theme-on-surface-variant" />
                                    </column>
                                @endif
                                <column class="flex-1 gap-1">
                                    <text class="text-base text-theme-on-background" :max-lines="2">{{ $place['name'] ?? '' }}</text>
                                    <text class="text-xs text-theme-muted" :max-lines="1">{{ ! empty($place['name_native']) ? $place['name_native'].' · ' : '' }}{{ $pilgrims > 0 ? Ui::plural('pilgrim', $pilgrims) : 'No pilgrims yet' }}</text>
                                </column>
                                @if ($near && empty($place['stamped']))
                                    <button label="Stamp" size="sm" @press="stamp({{ $id }})" />
                                @elseif ($place['metres'] !== null)
                                    <text class="text-sm text-theme-muted">{{ Ui::distance($place['metres']) }}</text>
                                @endif
                                @if (! empty($place['stamped']))
                                    <button icon="close" variant="ghost" size="sm" a11y-label="Take the {{ $place['name'] ?? '' }} stamp out of your book" @press="unstamp({{ $id }})" />
                                @endif
                            </row>
                        @endforeach
                    </column>
                    <column class="w-full px-4 gap-2">
                        <button :label="$locating === 'finding' ? 'Finding you…' : ($here ? 'Measure again' : 'How far am I?')" icon="location" variant="secondary" size="sm" :disabled="$locating === 'finding'" @press="locate" />
                        @if ($locating === 'failed')
                            <text class="text-sm text-theme-destructive">Your phone couldn't find you. Allow location for Koma in Settings, then try again.</text>
                        @endif
                    </column>
                </column>
            @endif

            {{-- Details --}}
            <column class="w-full px-4 gap-2">
                <text font="sans-bold" class="text-xs text-theme-muted">DETAILS</text>
                @foreach (array_filter([
                    'Format' => Ui::format($series['format'] ?? null),
                    'Episodes' => ! empty($series['episodes_count']) ? (string) $series['episodes_count'] : null,
                    'Length' => $minutes ? $minutes.' min' : null,
                    'Status' => $status,
                    'Season' => $season ?: null,
                    'Studio' => $series['studio'] ?? null,
                ]) as $label => $value)
                    <row class="w-full py-1">
                        <text class="w-[96] text-sm text-theme-muted">{{ $label }}</text>
                        <text class="flex-1 text-sm text-theme-on-background">{{ $value }}</text>
                    </row>
                @endforeach
                @if ($tags)
                    <row class="w-full gap-2 flex-wrap pt-2">
                        @foreach ($tags as $tag)
                            <row class="px-2 py-1 rounded-md bg-theme-tone">
                                <text class="text-xs text-theme-on-surface-variant">{{ $tag }}</text>
                            </row>
                        @endforeach
                    </row>
                @endif
            </column>
        </column>
    @endif

    <bottom-sheet :visible="$scoring" @dismiss="closeScore" detents="medium" a11y-label="Your score">
        <column class="w-full p-5 gap-4">
            <text font="sans-bold" class="text-xl text-theme-on-surface">Your score</text>
            <row class="w-full gap-2 flex-wrap">
                @for ($points = 10; $points >= 1; $points--)
                    <chip :label="(string) $points" :selected="($entry['score'] ?? null) === $points" @change="chooseScore({{ (int) $points }})" />
                @endfor
            </row>
            <button label="No score" variant="ghost" @press="chooseScore(0)" />
        </column>
    </bottom-sheet>
</refreshable>
