{{-- A fan's watchlist: what they watch, with their progress and score, narrowed by status. --}}
@php use App\Native\Ui; @endphp
<column class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @elseif ($lines === [])
        <column class="w-full px-4 pt-6">
            @include('native.partials.notice', ['icon' => 'bookmark', 'title' => 'Nothing here yet', 'text' => '@'.$handle.' hasn’t added a series to their watchlist yet.'])
        </column>
    @else
        <scroll-view horizontal class="w-full px-4 py-2">
            <row class="gap-2">
                <button label="All" size="sm" :variant="$status === '' ? 'primary' : 'secondary'" @press="show(-1)" />
                @foreach (array_values($statuses) as $index => $label)
                    <button :label="$label" size="sm" :variant="$status === array_keys($statuses)[$index] ? 'primary' : 'secondary'" @press="show({{ (int) $index }})" />
                @endforeach
            </row>
        </scroll-view>
        <list on-end-reached="more" :end-reached-buffer="8" on-refresh="refresh" class="w-full h-full">
            @forelse ($shown as $line)
                @php
                    $series = $line['series'];
                    $total = (int) ($series['episodes_count'] ?? 0);
                    $progress = $total > 0 ? min($line['progress'], $total).' / '.$total : (string) $line['progress'];
                @endphp
                @include('native.partials.series-row', ['series' => $series])
                <row class="w-full px-4 pb-3 gap-3">
                    <text font="sans-semibold" class="text-sm text-theme-accent">{{ $statuses[$line['status']] ?? ucfirst($line['status']) }}</text>
                    <text class="text-sm text-theme-on-surface-variant">{{ $progress }} {{ Ui::plural('episode', $total ?: (int) $line['progress']) }}</text>
                    @if ($line['score'] !== null)
                        <text class="text-sm text-theme-on-surface-variant">★ {{ $line['score'] }}</text>
                    @endif
                </row>
            @empty
                <column class="w-full px-4 pt-4">
                    <text class="text-base text-theme-on-surface-variant">Nothing {{ mb_strtolower($statuses[$status] ?? '') }} in what’s loaded.</text>
                </column>
            @endforelse
            @if ($next !== null)
                <column class="w-full px-4 py-4">
                    <button label="More" variant="secondary" class="w-full" @press="more" />
                </column>
            @endif
        </list>
    @endif
</column>
