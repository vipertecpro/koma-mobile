{{-- A new message: who to, and what to say. --}}
<scroll-view class="w-full h-full bg-theme-background">
    <column class="w-full p-4 pb-10 gap-4">
        <outlined-text-input ref="to" label="To" native:model.blur="to" autocapitalize="none" :max-length="31"
            :is-error="isset($fieldErrors['to'])" :supporting="$fieldErrors['to'][0] ?? 'An @handle, or choose below.'" />
        <outlined-text-input ref="body" label="Message" native:model.blur="body" multiline :min-lines="3" :max-lines="8" :max-length="$max" autocapitalize="sentences"
            :is-error="isset($fieldErrors['body'])" :supporting="$fieldErrors['body'][0] ?? 'If they don’t follow you, it arrives as a request.'" />
        <button ref="send" label="Send" icon="send" size="lg" class="w-full" @press="send" />

        @if ($contacts !== [])
            <text font="sans-bold" class="text-sm text-theme-on-surface-variant">PEOPLE YOU FOLLOW</text>
            <column class="w-full rounded-2xl bg-theme-surface border border-theme-outline">
                @foreach ($contacts as $index => $person)
                    @if ($index > 0)
                        <divider />
                    @endif
                    <pressable @press="pick({{ (int) $index }})" a11y-label="{{ $person['name'] ?? '' }}, @{{ $person['handle'] }}{{ $to === $person['handle'] ? ', chosen' : '' }}" press-opacity="0.85" class="w-full px-4 py-3">
                        <row class="w-full gap-3 items-center">
                            <column class="flex-1">
                                <text font="sans-semibold" class="text-base text-theme-on-surface" :max-lines="1">{{ $person['name'] ?? '' }}</text>
                                <text class="text-sm text-theme-on-surface-variant">{{ '@'.$person['handle'] }}</text>
                            </column>
                            @if ($to === $person['handle'])
                                <icon :ios="\App\Native\Ui::sf('check')" :android="\App\Native\Ui::material('check')" :size="18" class="text-theme-accent" />
                            @endif
                        </row>
                    </pressable>
                @endforeach
            </column>
        @endif
    </column>
</scroll-view>
