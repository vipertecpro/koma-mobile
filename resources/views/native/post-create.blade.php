{{-- The composer: words, up to four pictures with descriptions, the episode it's about, and the spoiler switch. --}}
@php
    use App\Native\Ui;
    use App\NativeComponents\PostCreate;
    $left = PostCreate::MAX_BODY - mb_strlen($body);
@endphp
<column class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @else
        <scroll-view class="w-full flex-1">
            <column class="w-full p-4 gap-4">
                @if ($seriesTitle)
                    <row class="w-full p-3 rounded-xl bg-theme-surface border border-theme-outline gap-2 items-center" a11y-label="About {{ $seriesTitle }}{{ $episode ? ', episode '.$episode : '' }}">
                        <icon :ios="Ui::sf('chat_bubble_outline')" :android="Ui::material('chat_bubble_outline')" :size="16" class="text-theme-on-surface-variant" />
                        <text class="flex-1 text-sm text-theme-on-surface" :max-lines="1">About {{ $seriesTitle }}{{ $episode ? ' · Episode '.$episode : '' }}</text>
                    </row>
                @endif

                <outlined-text-input
                    ref="body"
                    label="What's on your mind?"
                    native:model.debounce.600ms="body"
                    multiline
                    :min-lines="5"
                    :max-lines="14"
                    :max-length="PostCreate::MAX_BODY"
                    autocapitalize="sentences"
                    :is-error="isset($fieldErrors['body'])"
                    :supporting="$fieldErrors['body'][0] ?? ($left < 200 ? Ui::plural('character', max($left, 0)).' left' : null)"
                />

                @if ($pictures)
                    <column class="w-full gap-2">
                        @foreach ($pictures as $index => $picture)
                            <row class="w-full gap-3 items-center">
                                <image src="file://{{ $picture['path'] }}" fit="cover" :alt="$picture['alt']" class="w-[72] h-[72] rounded-lg bg-theme-surface-variant" />
                                <pressable @press="describe({{ (int) $index }})" a11y-label="Describe picture {{ $index + 1 }}" class="flex-1">
                                    <column class="gap-1">
                                        <text font="sans-semibold" class="text-sm text-theme-on-surface">Picture {{ $index + 1 }}</text>
                                        <text class="text-sm {{ $picture['alt'] !== '' ? 'text-theme-on-surface-variant' : 'text-theme-accent' }}" :max-lines="2">{{ $picture['alt'] !== '' ? $picture['alt'] : 'Add a description for people who can’t see it' }}</text>
                                    </column>
                                </pressable>
                                <pressable @press="removePicture({{ (int) $index }})" a11y-label="Remove picture {{ $index + 1 }}" class="p-2">
                                    <icon :ios="Ui::sf('close')" :android="Ui::material('close')" :size="18" class="text-theme-on-surface-variant" />
                                </pressable>
                            </row>
                        @endforeach
                    </column>
                @endif

                @if (count($pictures) < PostCreate::MAX_PICTURES)
                    <button :label="$pictures ? 'Add more pictures' : 'Add pictures'" icon="photo" variant="secondary" class="w-full" :disabled="$picking" @press="pickPictures" />
                @endif

                <toggle label="Mark as a spoiler" :value="$spoiler" @change="toggleSpoiler" a11y-hint="Fans who haven't seen it yet get it covered" />
                @if ($spoiler)
                    <text class="text-sm text-theme-on-surface-variant">{{ $seriesTitle ? 'Fans who haven’t seen '.($episode ? 'episode '.$episode : $seriesTitle).' see it covered.' : 'Fans see it covered until they choose to read it.' }}</text>
                @endif
            </column>
        </scroll-view>

        <column class="w-full px-4 py-2 bg-theme-surface border-t border-theme-outline">
            <button :label="$sending ? 'Posting…' : 'Post'" class="w-full" :disabled="$sending || $picking" @press="publish" />
        </column>
    @endif

    <bottom-sheet :visible="$describing !== null" @dismiss="closeDescription" detents="medium" a11y-label="Describe the picture">
        <column class="w-full p-5 gap-4">
            <text font="sans-bold" class="text-xl text-theme-on-surface">Describe the picture</text>
            <text class="text-sm text-theme-on-surface-variant">Screen readers read this out. Say what's in it, and any text it shows.</text>
            <outlined-text-input ref="alt" label="Description" native:model="alt" multiline :min-lines="3" :max-lines="6" :max-length="PostCreate::MAX_ALT" autocapitalize="sentences" />
            <button label="Save" class="w-full" @press="saveDescription" />
        </column>
    </bottom-sheet>
</column>
