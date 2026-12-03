{{-- Browse: search, Koma's lists, filters in a sheet, A to Z, and a list that loads as it scrolls. --}}
@php
    $active = count(array_filter([$filters['format'] ?? null, $filters['origin'] ?? null, $filters['genre'] ?? null]));
    $counts = collect($letters ?? [])->pluck('count', 'letter');
@endphp
<column class="w-full h-full bg-theme-background">
    <list on-end-reached="loadMore" on-refresh="reload" :end-reached-buffer="6" class="w-full h-full">
        <column class="w-full pt-2 pb-3 gap-3">
            <row class="w-full px-4 gap-2 items-center">
                <outlined-text-input
                    class="flex-1"
                    placeholder="Search by title"
                    native:model.blur="query"
                    leading-icon="search"
                    autocapitalize="none"
                    :max-length="100"
                    a11y-label="Search by title"
                    @submit="search"
                />
                <button
                    :label="$active ? 'Filters · '.$active : 'Filters'"
                    icon="filter"
                    variant="secondary"
                    size="sm"
                    a11y-hint="Type, origin and genre"
                    @press="openFilters"
                />
            </row>

            <scroll-view horizontal :shows-indicators="false" class="w-full">
                <row class="px-4 gap-2">
                    @foreach ($menu['lists'] as $index => $list)
                        <chip :label="$list['label']" :selected="$current === $list" @change="chooseList({{ (int) $index }})" />
                    @endforeach
                </row>
            </scroll-view>

            @if ($chips)
                <row class="w-full px-4 gap-2 flex-wrap items-center">
                    @foreach ($chips as $index => $chip)
                        <chip :label="$chip['label']" icon="close" selected a11y-label="Remove filter: {{ $chip['label'] }}" @change="removeChip({{ (int) $index }})" />
                    @endforeach
                    <button label="Clear filters" variant="ghost" size="sm" @press="clearFilters" />
                </row>
            @endif

            @if ($letters !== null)
                <scroll-view horizontal :shows-indicators="false" class="w-full">
                    <row class="px-4 gap-2">
                        <chip label="All" :selected="($filters['letter'] ?? null) === null" @change="chooseLetter(-1)" />
                        @foreach (\App\NativeComponents\SeriesBrowse::LETTERS as $index => $letter)
                            @php $here = ($filters['letter'] ?? null) === $letter; @endphp
                            <chip
                                :label="$letter === '0' ? '#' : strtoupper($letter)"
                                :selected="$here"
                                :disabled="! $here && ($counts[$letter] ?? 0) === 0"
                                a11y-label="{{ $letter === '0' ? 'Titles starting with a number or symbol' : 'Titles starting with '.strtoupper($letter) }}"
                                @change="chooseLetter({{ (int) $index }})"
                            />
                        @endforeach
                    </row>
                </scroll-view>
            @endif
        </column>

        @if ($failure)
            @include('native.partials.failure')
        @elseif ($series === [])
            <column class="w-full px-4 pt-6">
                @include('native.partials.notice', [
                    'icon' => 'search_off',
                    'title' => 'Nothing matches',
                    'text' => 'Try a shorter title, or fewer filters.',
                    'action' => 'Show everything',
                    'press' => 'clearFilters',
                    'variant' => 'secondary',
                ])
            </column>
        @else
            @foreach ($series as $item)
                @include('native.partials.series-row', ['series' => $item])
            @endforeach

            @if ($hasMore)
                <column class="w-full px-4 py-4">
                    <button label="More series" variant="secondary" class="w-full" @press="loadMore" />
                </column>
            @endif
        @endif
    </list>

    <bottom-sheet :visible="$filtering" @dismiss="closeFilters" detents="medium,large" a11y-label="Filters">
        <scroll-view class="w-full">
            <column class="w-full p-5 gap-5">
                <text font="sans-bold" class="text-xl text-theme-on-surface">Filters</text>

                @foreach (['format' => ['Type', $menu['formats']], 'origin' => ['Origin', $menu['origins']]] as $group => [$heading, $options])
                    @if ($options)
                        <column class="w-full gap-2">
                            <text font="sans-bold" class="text-sm text-theme-on-surface-variant">{{ $heading }}</text>
                            <row class="w-full gap-2 flex-wrap">
                                @foreach ($options as $index => $option)
                                    <chip :label="$option['label']" :selected="$draft[$group] === $option['value']" @change="{{ $group === 'format' ? 'pickFormat' : 'pickOrigin' }}({{ (int) $index }})" />
                                @endforeach
                            </row>
                        </column>
                    @endif
                @endforeach

                @if ($menu['genres'])
                    <column class="w-full gap-2">
                        <text font="sans-bold" class="text-sm text-theme-on-surface-variant">Genre</text>
                        <row class="w-full gap-2 flex-wrap">
                            @foreach ($menu['genres'] as $index => $genre)
                                <chip :label="$genre" :selected="$draft['genre'] === $genre" @change="pickGenre({{ (int) $index }})" />
                            @endforeach
                        </row>
                    </column>
                @endif

                <button label="Show results" size="lg" class="w-full" @press="applyFilters" />
            </column>
        </scroll-view>
    </bottom-sheet>
</column>
