{{-- A post and its discussion, with the composer pinned above the keyboard. --}}
@php
    $covered = $post !== null && ! empty($post['covered']);
    $count = (int) ($post['comments_count'] ?? 0);
@endphp
<column class="w-full h-full bg-theme-background">
    <refreshable @refresh="refresh" class="w-full flex-1">
        @if ($failure)
            @include('native.partials.failure')
        @elseif ($post)
            <column class="w-full pb-6">
                @include('native.partials.post-card', ['post' => $post, 'large' => true])
                @if (! empty($post['is_own']) && empty($post['removed']))
                    <row class="w-full px-4 pb-2">
                        <button label="Delete post" icon="delete" variant="ghost" size="sm" @press="deletePost({{ (int) $post['id'] }})" />
                    </row>
                @endif
                <divider />

                <row class="w-full px-4 pt-4 pb-2 items-center">
                    <text font="sans-bold" class="flex-1 text-lg text-theme-on-background">{{ $count === 0 ? 'Comments' : \App\Native\Ui::plural('comment', $count) }}</text>
                </row>

                @if ($covered)
                    <text class="px-4 text-sm text-theme-on-surface-variant">The comments are covered too: what people answer gives the spoiler away.</text>
                @elseif ($comments === [])
                    <text class="px-4 text-sm text-theme-on-surface-variant">No comments yet. Start the conversation.</text>
                @else
                    @foreach ($comments as $thread)
                        @include('native.partials.comment', ['comment' => $thread])
                        @foreach ($thread['replies'] ?? [] as $replyLine)
                            @include('native.partials.comment', ['comment' => $replyLine, 'reply' => true])
                        @endforeach
                        @if (! empty($thread['replies_next']) || (int) ($thread['replies_count'] ?? 0) > count($thread['replies'] ?? []))
                            <row class="w-full pl-14 pr-4 py-1">
                                <button label="More replies" variant="ghost" size="sm" @press="moreReplies({{ (int) $thread['id'] }})" />
                            </row>
                        @endif
                    @endforeach
                    @if ($olderComments !== null)
                        <column class="w-full px-4 py-3">
                            <button label="Older comments" variant="secondary" class="w-full" @press="olderComments" />
                        </column>
                    @endif
                @endif
            </column>
        @endif
    </refreshable>

    @if (! $failure && $post && ! $covered)
        <column class="w-full px-3 py-2 bg-theme-surface border-t border-theme-outline">
            <column class="w-full gap-2">
                @if ($replyingTo !== null)
                    <row class="w-full gap-2 items-center">
                        <text class="flex-1 text-sm text-theme-on-surface-variant" :max-lines="1">Replying to {{ $replyingToName }}</text>
                        <pressable @press="cancelReply" a11y-label="Stop replying" class="p-1">
                            <icon :ios="\App\Native\Ui::sf('close')" :android="\App\Native\Ui::material('close')" :size="16" class="text-theme-on-surface-variant" />
                        </pressable>
                    </row>
                @endif
                <row class="w-full gap-2 items-end">
                    <outlined-text-input
                        class="flex-1"
                        :placeholder="$replyingTo !== null ? 'Write a reply' : 'Add a comment'"
                        native:model.debounce.600ms="body"
                        multiline
                        :min-lines="1"
                        :max-lines="5"
                        :max-length="\App\NativeComponents\PostShow::MAX_COMMENT"
                        autocapitalize="sentences"
                        :is-error="isset($fieldErrors['body'])"
                        :supporting="$fieldErrors['body'][0] ?? null"
                        a11y-label="{{ $replyingTo !== null ? 'Your reply' : 'Your comment' }}"
                    />
                    <button label="Send" size="sm" :disabled="$sending" @press="send" />
                </row>
                <toggle label="Mark as a spoiler" :value="$spoiler" @change="toggleSpoiler" />
            </column>
        </column>
    @endif
</column>
