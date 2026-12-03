{{-- A new group: a name and people the fan follows. --}}
<scroll-view class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @else
        <column class="w-full p-4 pb-10 gap-4">
            <outlined-text-input ref="name" label="Group name" native:model.blur="name" :max-length="$nameMax"
                :is-error="isset($fieldErrors['name'])" :supporting="$fieldErrors['name'][0] ?? 'Followers join at once; anyone else is invited.'" />
            <button ref="create" :label="$picked === [] ? 'Create group' : 'Create group with '.count($picked)" size="lg" :disabled="$creating" class="w-full" @press="create" />

            @if ($contacts === [])
                @include('native.partials.notice', ['icon' => 'people', 'title' => 'Nobody to add yet', 'text' => 'Groups start from people you follow. Follow some fans first.'])
            @else
                <column class="w-full rounded-2xl bg-theme-surface border border-theme-outline">
                    @foreach ($contacts as $index => $person)
                        @php $on = in_array($index, $picked, true); @endphp
                        @if ($index > 0)
                            <divider />
                        @endif
                        <pressable @press="toggle({{ (int) $index }})" a11y-label="{{ $person['name'] ?? '' }}{{ $on ? ', chosen' : '' }}" press-opacity="0.85" class="w-full px-4 py-3">
                            <row class="w-full gap-3 items-center">
                                <column class="flex-1">
                                    <text font="sans-semibold" class="text-base text-theme-on-surface" :max-lines="1">{{ $person['name'] ?? '' }}</text>
                                    <text class="text-sm text-theme-on-surface-variant">{{ '@'.$person['handle'] }}</text>
                                </column>
                                @if ($on)
                                    <icon :ios="\App\Native\Ui::sf('check')" :android="\App\Native\Ui::material('check')" :size="18" class="text-theme-accent" />
                                @endif
                            </row>
                        </pressable>
                    @endforeach
                </column>
            @endif
        </column>
    @endif
</scroll-view>
