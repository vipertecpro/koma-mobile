{{-- Messages: inbox or requests, one conversation per row, newest activity first. --}}
@php use App\Native\Ui; @endphp
<column class="w-full h-full bg-theme-background">
    <row class="w-full px-4 pt-2 pb-2 gap-2">
        <button ref="inbox" :label="'Inbox'.($unread['inbox'] > 0 ? ' · '.$unread['inbox'] : '')" size="sm" :variant="$folder === 'inbox' ? 'primary' : 'secondary'" class="flex-1" @press="showFolder(0)" />
        <button ref="requests" :label="'Requests'.($unread['requests'] > 0 ? ' · '.$unread['requests'] : '')" size="sm" :variant="$folder === 'requests' ? 'primary' : 'secondary'" class="flex-1" @press="showFolder(1)" />
    </row>

    @if ($failure)
        @include('native.partials.failure')
    @elseif ($conversations === [])
        <column class="w-full px-4 pt-4 gap-3">
            @if ($folder === 'requests')
                @include('native.partials.notice', ['icon' => 'mail', 'title' => 'No requests', 'text' => 'When someone you don’t follow writes to you, it waits here until you accept or decline.'])
            @else
                @include('native.partials.notice', ['icon' => 'mail', 'title' => 'No messages yet', 'text' => 'Write to a fan you follow, or start a group.', 'action' => 'Message someone', 'press' => 'compose'])
            @endif
        </column>
    @else
        <list on-end-reached="more" :end-reached-buffer="6" on-refresh="refresh" class="w-full h-full">
            @foreach ($conversations as $index => $conversation)
                @php
                    $last = is_array($conversation['last'] ?? null) ? $conversation['last'] : null;
                    $unreadHere = (int) ($conversation['unread'] ?? 0);
                    $title = (string) ($conversation['title'] ?? '');
                    $preview = $last ? (($last['by_me'] ?? false) ? 'You: ' : (($conversation['kind'] ?? '') === 'group' && is_string($last['author'] ?? null) ? $last['author'].': ' : '')).($last['text'] ?? '') : 'No messages yet';
                @endphp
                <pressable @press="open({{ (int) $index }})" a11y-label="{{ $title }}{{ $unreadHere > 0 ? ', unread: '.$unreadHere : '' }}. {{ $preview }}" press-opacity="0.85" class="w-full px-4 py-3">
                    <row class="w-full gap-3 items-center">
                        <column class="w-[44] h-[44] rounded-full {{ ($conversation['kind'] ?? '') === 'group' ? 'bg-theme-primary' : 'bg-theme-secondary' }} items-center justify-center">
                            <text font="sans-bold" class="text-base {{ ($conversation['kind'] ?? '') === 'group' ? 'text-theme-on-primary' : 'text-theme-on-secondary' }}">{{ mb_strtoupper(mb_substr($title ?: '?', 0, 1)) }}</text>
                        </column>
                        <column class="flex-1 gap-1">
                            <row class="w-full gap-2 items-center">
                                <text :font="$unreadHere > 0 ? 'sans-bold' : 'sans-semibold'" class="flex-1 text-base text-theme-on-background" :max-lines="1">{{ $title }}</text>
                                @if ($last)
                                    <text class="text-xs text-theme-on-surface-variant">{{ Ui::ago($last['at'] ?? null) }}</text>
                                @endif
                            </row>
                            <row class="w-full gap-2 items-center">
                                <text class="flex-1 text-sm {{ $unreadHere > 0 ? 'text-theme-on-background' : 'text-theme-on-surface-variant' }}" :max-lines="1">{{ $preview }}</text>
                                @if ($unreadHere > 0)
                                    <column class="px-2 rounded-full bg-theme-primary">
                                        <text font="sans-bold" class="text-xs text-theme-on-primary">{{ $unreadHere > 99 ? '99+' : $unreadHere }}</text>
                                    </column>
                                @endif
                            </row>
                        </column>
                    </row>
                </pressable>
            @endforeach
            @if ($next !== null)
                <column class="w-full px-4 py-4">
                    <button label="More" variant="secondary" class="w-full" @press="more" />
                </column>
            @else
                <text class="w-full px-4 py-4 text-xs text-theme-on-surface-variant text-center">That’s everything.</text>
            @endif
        </list>
    @endif

    <row class="w-full px-4 py-3 gap-2">
        <button ref="compose" label="New message" icon="edit" class="flex-1" @press="compose" />
        <button ref="group" label="New group" icon="people" variant="secondary" class="flex-1" @press="newGroup" />
    </row>
    <toggle label="Read receipts (they’re mutual)" :value="$readReceipts" @change="toggleReceipts" />
</column>
