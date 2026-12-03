{{-- An episode in its series' colour: what it is, the fan's place in it, and its discussion behind the shield. --}}
@php
    use App\Native\Ui;
    $meta = implode(' · ', array_filter([$episode['aired'] ?? 'Not aired yet', ! empty($episode['duration_minutes']) ? $episode['duration_minutes'].' min' : null]));
    $path = Ui::path('/series/', $slug);
@endphp
<refreshable @refresh="refresh" class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @else
        <column class="w-full pb-10 gap-5">
            <column class="w-full px-4 pt-5 pb-5 gap-2 bg-theme-series-soft">
                @if ($path)
                    <pressable @navigate="$path" a11y-label="{{ $series['title'] ?? '' }}" class="self-start">
                        <text font="sans-bold" class="text-xs text-theme-accent" :max-lines="1">{{ mb_strtoupper($series['title'] ?? '') }}</text>
                    </pressable>
                @endif
                <text font="mono" class="text-sm text-theme-on-surface-variant">EPISODE {{ str_pad((string) $number, 2, '0', STR_PAD_LEFT) }}</text>
                <text font="sans-bold" class="text-2xl text-theme-on-background" :max-lines="3">{{ $episode['title'] ?? 'Episode '.$number }}</text>
                <text class="text-sm text-theme-on-surface-variant">{{ $meta }}</text>
            </column>

            <column class="w-full px-4 gap-3">
                @if ($watched)
                    <row class="w-full p-3 rounded-xl bg-theme-success-soft gap-2 items-center">
                        <icon :ios="Ui::sf('check')" :android="Ui::material('check')" :size="18" class="text-theme-success" />
                        <text class="flex-1 text-sm text-theme-on-surface">You've watched this one.</text>
                    </row>
                @else
                    <button label="I've watched it" icon="check" class="w-full" :disabled="$marking" @press="markWatched" />
                @endif

                @if ($covered)
                    <row class="w-full p-4 rounded-xl bg-theme-surface border border-theme-outline gap-3">
                        <icon :ios="Ui::sf('shield')" :android="Ui::material('shield')" :size="20" class="text-theme-accent" />
                        <column class="flex-1 gap-1">
                            <text font="sans-bold" class="text-base text-theme-on-surface">Spoiler shield is up</text>
                            <text class="text-sm text-theme-on-surface-variant">{{ $progress > 0 ? "You're at episode {$progress}." : "You haven't started this series." }} Posts about episode {{ $number }} stay covered until you've watched it.</text>
                        </column>
                    </row>
                @endif

                <row class="w-full gap-2">
                    <button label="‹ Previous" variant="secondary" size="sm" class="flex-1" :disabled="$previous === null" @press="previousEpisode" />
                    <button label="Next ›" variant="secondary" size="sm" class="flex-1" :disabled="$next === null" @press="nextEpisode" />
                </row>
            </column>

            <column class="w-full gap-2">
                <row class="w-full px-4 items-center">
                    <text font="sans-bold" class="flex-1 text-lg text-theme-on-background">Discussion</text>
                    <button label="Post" icon="edit" variant="ghost" size="sm" a11y-label="Post about this episode" @press="compose" />
                </row>
                @include('native.partials.posts', [
                    'emptyTitle' => 'Nobody has posted yet',
                    'emptyText' => 'Say what you thought of episode '.$number.'. Mark it as a spoiler if it gives anything away.',
                ])
            </column>
        </column>
    @endif
</refreshable>
