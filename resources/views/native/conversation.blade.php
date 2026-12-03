{{-- One conversation: messages oldest first, messages still sending or not sent, and the box to write in. --}}
@php use App\Native\Ui; @endphp
<column class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @elseif ($conversation)
        <scroll-view class="flex-1 w-full">
            <column class="w-full px-4 py-3 gap-2" a11y-label="Messages">
                @if ($older !== null)
                    <button label="Earlier messages" variant="ghost" size="sm" class="w-full" @press="earlier" />
                @else
                    <text class="w-full text-xs text-theme-on-surface-variant text-center">The start of your conversation</text>
                @endif

                @if ($messages === [] && $outbox === [])
                    @include('native.partials.notice', ['icon' => 'mail', 'title' => 'Say hello', 'text' => ! empty($conversation['disappear_after']) ? 'Messages here disappear after a while, so older ones may be gone.' : 'Nothing has been said yet.'])
                @endif

                @foreach ($messages as $message)
                    @if (($message['kind'] ?? 'text') !== 'text')
                        <text class="w-full py-1 text-xs text-theme-on-surface-variant text-center">{{ $message['event']['description'] ?? '' }}</text>
                    @else
                        @php
                            $mine = ! empty($message['by_me']);
                            $author = $mine ? 'You' : ($names[$message['author_id'] ?? 0] ?? 'Someone');
                        @endphp
                        <row class="w-full {{ $mine ? 'justify-end' : 'justify-start' }}">
                            <column class="max-w-[300] px-3 py-2 rounded-2xl gap-1 {{ $mine ? 'bg-theme-primary' : 'bg-theme-surface-variant' }}"
                                a11y-label="{{ $author }}: {{ $message['text'] ?? '' }}, {{ Ui::ago($message['at'] ?? null) }}">
                                @if (! $mine && ($conversation['kind'] ?? '') === 'group')
                                    <text font="sans-semibold" class="text-xs text-theme-accent">{{ $author }}</text>
                                @endif
                                <text class="text-base {{ $mine ? 'text-theme-on-primary' : 'text-theme-on-surface' }}">{{ $message['text'] ?? '' }}</text>
                                <text class="text-xs {{ $mine ? 'text-theme-on-primary' : 'text-theme-on-surface-variant' }}">{{ Ui::ago($message['at'] ?? null) }}{{ ! empty($message['expires_at']) ? ' · disappears' : '' }}</text>
                            </column>
                        </row>
                    @endif
                @endforeach

                @foreach ($outbox as $index => $pending)
                    <row class="w-full justify-end">
                        <column class="max-w-[300] px-3 py-2 rounded-2xl gap-1 bg-theme-primary" a11y-label="You: {{ $pending['body'] }}, {{ $pending['failed'] ? 'not sent' : 'sending' }}">
                            <text class="text-base text-theme-on-primary">{{ $pending['body'] }}</text>
                            <text class="text-xs text-theme-on-primary">{{ $pending['failed'] ? 'Not sent' : 'Sending…' }}</text>
                        </column>
                    </row>
                    @if ($pending['failed'])
                        <column class="w-full items-end gap-1">
                            @if ($pending['reason'])
                                <text class="text-xs text-theme-error">{{ $pending['reason'] }}</text>
                            @endif
                            <row class="gap-2">
                                <button label="Delete" variant="ghost" size="sm" @press="discard({{ (int) $pending['n'] }})" />
                                <button label="Retry" variant="secondary" size="sm" @press="resend({{ (int) $pending['n'] }})" />
                            </row>
                        </column>
                    @endif
                @endforeach
            </column>
        </scroll-view>

        <column class="w-full px-4 pt-2 pb-4 gap-2 border-t border-theme-outline bg-theme-surface">
            @if ($isRequest)
                <text class="text-sm text-theme-on-surface">{{ $conversation['title'] ?? 'They' }} wants to message you. They won’t know if you decline.</text>
                <row class="w-full gap-2">
                    <button ref="decline" label="Decline" variant="secondary" class="flex-1" @press="decline" />
                    <button ref="accept" label="Accept" class="flex-1" @press="accept" />
                </row>
            @elseif ($conversation['send_block'])
                <text class="text-sm text-theme-on-surface-variant">{{ $conversation['send_block'] }}</text>
            @else
                <row class="w-full gap-2 items-end">
                    <outlined-text-input ref="body" label="Message" native:model.blur="body" multiline :min-lines="1" :max-lines="5" :max-length="$max" autocapitalize="sentences"
                        class="flex-1" :is-error="isset($fieldErrors['body'])" :supporting="$fieldErrors['body'][0] ?? null" />
                    <button ref="send" label="Send" icon="send" @press="send" />
                </row>
            @endif
            <button ref="settings" label="Conversation settings" variant="ghost" size="sm" class="w-full" @press="openSettings" />
        </column>
    @endif
</column>
