{{--
    One post. A covered spoiler shows only the tape: the server didn't send what's under it.
    Needs: $post; optional $large (the post's own screen: full text, no comment count).
--}}
@php
    $large = $large ?? false;
    $id = (int) ($post['id'] ?? 0);
    $author = $post['author'] ?? [];
    $avatar = \App\Native\Ui::image($author['avatar_url'] ?? null);
    $profile = \App\Native\Ui::profile($author['handle'] ?? null);
    $series = is_array($post['series'] ?? null) ? $post['series'] : null;
    $episode = is_int($post['episode'] ?? null) ? $post['episode'] : null;
    $about = $series ? \App\Native\Ui::path('/series/', $series['slug'] ?? null) : null;
    $about = $about && $episode ? $about.'/episodes/'.$episode : $about;
    $colour = \App\Native\Ui::colour($series['theme_colour'] ?? null) ?? '#d92a62';
    $pictures = array_values(array_filter($post['pictures'] ?? [], fn ($p) => is_array($p) && \App\Native\Ui::image($p['url'] ?? null)));
    $count = (int) ($post['pictures_count'] ?? 0);
    $comments = (int) ($post['comments_count'] ?? 0);
    $name = (string) ($author['name'] ?? '');
@endphp
<column class="w-full px-4 py-3 gap-2">
    <row class="w-full gap-3 items-center">
        <pressable @navigate="$profile ?? '/'" a11y-label="{{ $name }}, @{{ $author['handle'] ?? '' }}" class="flex-1">
            <row class="gap-3 items-center">
                @if ($avatar)
                    <image :src="$avatar" fit="cover" class="w-[40] h-[40] rounded-full bg-theme-surface-variant" />
                @else
                    <column class="w-[40] h-[40] rounded-full bg-theme-secondary items-center justify-center">
                        <text font="sans-bold" class="text-base text-theme-on-secondary">{{ mb_strtoupper(mb_substr($name ?: '?', 0, 1)) }}</text>
                    </column>
                @endif
                <column class="flex-1">
                    <row class="gap-1 items-center">
                        <text font="sans-semibold" class="text-base text-theme-on-surface" :max-lines="1">{{ $name }}</text>
                        @if (! empty($author['verified']))
                            <icon :ios="\App\Native\Ui::sf('verified')" :android="\App\Native\Ui::material('verified')" :size="15" class="text-theme-accent" a11y-label="Verified" />
                        @endif
                    </row>
                    <text class="text-sm text-theme-on-surface-variant" :max-lines="1">{{ '@'.($author['handle'] ?? '') }} · {{ \App\Native\Ui::ago($post['posted_at'] ?? null) }}</text>
                </column>
            </row>
        </pressable>
        @if (! empty($post['is_own']) && empty($post['removed']) && ! $large)
            <pressable @press="deletePost({{ $id }})" a11y-label="Delete this post" class="p-2">
                <icon :ios="\App\Native\Ui::sf('delete')" :android="\App\Native\Ui::material('delete')" :size="20" class="text-theme-on-surface-variant" />
            </pressable>
        @endif
    </row>

    @if (! empty($post['removed']))
        <row class="w-full p-3 rounded-lg bg-theme-surface-variant gap-2">
            <icon :ios="\App\Native\Ui::sf('shield')" :android="\App\Native\Ui::material('shield')" :size="16" class="text-theme-on-surface-variant" />
            <text class="flex-1 text-sm text-theme-on-surface-variant">Only you can see this: Koma's moderators removed it{{ ! empty($post['removed']['reason']) ? ' (“'.$post['removed']['reason'].'”)' : '' }}.{{ $count > 0 && $pictures === [] ? ' Its pictures are no longer shown anywhere.' : '' }}</text>
        </row>
    @endif

    @if (! empty($post['covered']))
        @php
            $what = $series ? ($series['title'] ?? '').($episode ? ' episode '.$episode : '') : 'something you may not have seen';
        @endphp
        <column class="w-full p-4 rounded-xl bg-theme-surface-variant border-2 border-[{{ $colour }}] gap-2">
            <text font="sans-bold" class="text-xs text-[{{ $colour }}]">ネタバレ注意</text>
            <text font="sans-bold" class="text-base text-theme-on-surface">Spoiler for {{ $what }}</text>
            <text class="text-sm text-theme-on-surface-variant">{{ $count > 0 ? 'Text and '.($count === 1 ? 'a picture' : $count.' pictures').", covered until you've seen it." : "Covered until you've seen it." }}</text>
            <pressable @navigate="'/p/' . $id, ['show' => true]" a11y-label="Show the spoiler anyway" class="self-start py-1">
                <row class="gap-1 items-center">
                    <icon :ios="\App\Native\Ui::sf('visibility')" :android="\App\Native\Ui::material('visibility')" :size="16" class="text-theme-accent" />
                    <text font="sans-semibold" class="text-sm text-theme-accent">Show anyway</text>
                </row>
            </pressable>
        </column>
    @else
        @if (! empty($post['body']))
            @if ($large)
                <text class="text-base text-theme-on-surface" select-text>{{ $post['body'] }}</text>
            @else
                <pressable @navigate="'/p/' . $id" a11y-label="Open the post">
                    <text class="text-base text-theme-on-surface" :max-lines="12">{{ $post['body'] }}</text>
                </pressable>
            @endif
        @endif
        @if ($pictures)
            <row class="w-full gap-2">
                @foreach (array_slice($pictures, 0, 4) as $index => $picture)
                    <pressable @press="viewPicture({{ $id }}, {{ (int) $index }})" a11y-label="{{ ! empty($picture['alt']) ? 'Open picture: '.$picture['alt'] : 'Open picture '.($index + 1) }}" class="flex-1">
                        <image :src="$picture['url']" fit="cover" :alt="$picture['alt'] ?? ''" class="w-full h-[{{ count($pictures) === 1 ? 220 : 140 }}] rounded-lg bg-theme-surface-variant" />
                    </pressable>
                @endforeach
            </row>
        @endif
    @endif

    <row class="w-full gap-3 items-center">
        @if ($series && $about)
            <pressable @navigate="$about" a11y-label="{{ ($series['title'] ?? '').($episode ? ', episode '.$episode : '') }}" class="flex-1">
                <row class="gap-2 items-center">
                    <column class="w-[8] h-[8] rounded-full bg-[{{ $colour }}]" />
                    <text class="text-sm text-theme-on-surface-variant" :max-lines="1">{{ $series['title'] ?? '' }}{{ $episode ? ' · Ep '.$episode : '' }}</text>
                </row>
            </pressable>
        @else
            <spacer />
        @endif
        @if (! empty($post['spoiler']) && empty($post['covered']))
            <text font="sans-bold" class="text-xs text-theme-destructive">SPOILER</text>
        @endif
        @unless ($large)
            <pressable @navigate="'/p/' . $id" a11y-label="{{ $comments }} {{ $comments === 1 ? 'comment' : 'comments' }}" class="py-1 px-2">
                <row class="gap-1 items-center">
                    <icon :ios="\App\Native\Ui::sf('chat_bubble_outline')" :android="\App\Native\Ui::material('chat_bubble_outline')" :size="16" class="text-theme-on-surface-variant" />
                    @if ($comments > 0)
                        <text class="text-sm text-theme-on-surface-variant">{{ number_format($comments) }}</text>
                    @endif
                </row>
            </pressable>
        @endunless
    </row>
</column>
