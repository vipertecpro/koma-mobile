{{-- A conversation's settings: name, timer, members, leave. --}}
@php use App\Native\Ui; @endphp
<scroll-view class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @elseif ($conversation)
        @php $group = $conversation['kind'] === 'group'; $admin = $isAdmin; @endphp
        <column class="w-full p-4 pb-10 gap-5">
            @if ($group && $admin)
                <column class="w-full gap-2">
                    <outlined-text-input ref="name" label="Group name" native:model.blur="name" :max-length="$nameMax"
                        :is-error="isset($fieldErrors['name'])" :supporting="$fieldErrors['name'][0] ?? null" @submit="rename" />
                    <button ref="rename" label="Rename" variant="secondary" class="w-full" @press="rename" />
                </column>
            @endif

            <column class="w-full gap-2">
                <text font="sans-bold" class="text-sm text-theme-on-surface-variant">DISAPPEARING MESSAGES</text>
                @if ($admin && ! $conversation['send_block'])
                    <row class="w-full gap-2">
                        @foreach (array_values($timers) as $index => $label)
                            <button :label="$label" size="sm" :variant="$timer === array_keys($timers)[$index] ? 'primary' : 'secondary'" class="flex-1" @press="setTimer({{ (int) $index }})" />
                        @endforeach
                    </row>
                    <text class="text-xs text-theme-on-surface-variant">Applies to messages sent after you set it.</text>
                @else
                    <text class="text-base text-theme-on-surface">{{ $timers[$timer] }}</text>
                @endif
            </column>

            <column class="w-full gap-2">
                <text font="sans-bold" class="text-sm text-theme-on-surface-variant">{{ $group ? count($conversation['members']).' '.Ui::plural('MEMBER', count($conversation['members'])) : 'PEOPLE' }}</text>
                <column class="w-full rounded-2xl bg-theme-surface border border-theme-outline">
                    @foreach ($conversation['members'] as $index => $member)
                        @if ($index > 0)
                            <divider />
                        @endif
                        @php $person = $member['person']; $me = ! empty($member['is_me']); @endphp
                        <row class="w-full px-4 py-3 gap-3 items-center">
                            <column class="flex-1 gap-1">
                                <text font="sans-semibold" class="text-base text-theme-on-surface" :max-lines="1">{{ $person['name'] ?? '' }}{{ $me ? ' (you)' : '' }}</text>
                                <text class="text-sm text-theme-on-surface-variant" :max-lines="1">{{ '@'.$person['handle'] }}{{ ($member['role'] ?? '') === 'admin' ? ' · admin' : '' }}{{ ($member['status'] ?? '') === 'request' ? ' · invited' : '' }}</text>
                            </column>
                            @if ($group && $admin && ! $me)
                                <button :label="($member['role'] ?? '') === 'admin' ? 'Make member' : 'Make admin'" variant="ghost" size="sm" @press="toggleAdmin({{ (int) $index }})" />
                                <button label="Remove" variant="ghost" size="sm" a11y-label="Remove {{ $person['name'] ?? '' }}" @press="askRemove({{ (int) $index }})" />
                            @endif
                        </row>
                    @endforeach
                </column>
            </column>

            @if ($group && $admin)
                <column class="w-full gap-2">
                    <outlined-text-input ref="add" label="Add people" native:model.blur="add" autocapitalize="none" :max-length="600"
                        :is-error="isset($fieldErrors['handles'])" :supporting="$fieldErrors['handles'][0] ?? '@handles, separated by spaces or commas.'" @submit="addMembers" />
                    <button ref="add-members" label="Add" variant="secondary" class="w-full" @press="addMembers" />
                </column>
            @endif

            @if ($group)
                @php $mine = array_key_first(array_filter($conversation['members'], fn ($m) => ! empty($m['is_me']))); @endphp
                @if ($mine !== null)
                    <button ref="leave" label="Leave group" variant="secondary" class="w-full" @press="askRemove({{ (int) $mine }})" />
                @endif
            @endif
        </column>
    @endif
</scroll-view>
