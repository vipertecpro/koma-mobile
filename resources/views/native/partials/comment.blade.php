{{-- A comment or a reply. Needs: $comment; optional $reply (indented, no thread under it). --}}
@php
    use App\Native\Ui;
    $reply = $reply ?? false;
    $cid = (int) ($comment['id'] ?? 0);
    $author = $comment['author'] ?? [];
    $name = (string) ($author['name'] ?? '');
    $avatar = Ui::image($author['avatar_url'] ?? null);
    $size = $reply ? 28 : 34;
@endphp
<row class="w-full {{ $reply ? 'pl-14 pr-4' : 'px-4' }} py-2 gap-3 items-start">
    @if ($avatar)
        <image :src="$avatar" fit="cover" class="w-[{{ $size }}] h-[{{ $size }}] rounded-full bg-theme-surface-variant" />
    @else
        <column class="w-[{{ $size }}] h-[{{ $size }}] rounded-full bg-theme-secondary items-center justify-center">
            <text font="sans-bold" class="text-sm text-theme-on-secondary">{{ mb_strtoupper(mb_substr($name ?: '?', 0, 1)) }}</text>
        </column>
    @endif
    <column class="flex-1 gap-1">
        <row class="gap-1 items-center">
            <text font="sans-semibold" class="text-sm text-theme-on-surface" :max-lines="1">{{ $name }}</text>
            <text class="text-xs text-theme-muted" :max-lines="1">{{ '@'.($author['handle'] ?? '') }} · {{ Ui::ago($comment['posted_at'] ?? null) }}</text>
        </row>
        @if (! empty($comment['removed']))
            <text class="text-sm text-theme-muted">Koma's moderators removed this comment. Only you can see that it was here.</text>
        @elseif (! empty($comment['covered']))
            <text class="text-sm text-theme-muted">Spoiler, covered until you've seen it.</text>
        @else
            <text class="text-base text-theme-on-surface" select-text>{{ $comment['body'] ?? '' }}</text>
            @if (! empty($comment['spoiler']))
                <text font="sans-bold" class="text-xs text-theme-destructive">SPOILER</text>
            @endif
        @endif
        <row class="gap-4 items-center">
            @if (empty($comment['removed']))
                <pressable @press="replyTo({{ $cid }})" a11y-label="Reply to {{ $name }}" class="py-1">
                    <text font="sans-semibold" class="text-sm text-theme-on-surface-variant">Reply</text>
                </pressable>
            @endif
            @if (! empty($comment['can_delete']))
                <pressable @press="deleteComment({{ $cid }})" a11y-label="Delete {{ $name }}'s comment" class="py-1">
                    <text font="sans-semibold" class="text-sm text-theme-on-surface-variant">Delete</text>
                </pressable>
            @endif
        </row>
    </column>
</row>
