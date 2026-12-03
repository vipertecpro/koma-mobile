{{--
    A screen's posts (App\Native\Concerns\ListsPosts): the cards, "Older posts", and the picture
    viewer. Needs: $posts, $older, $picture; $emptyTitle and $emptyText for when there are none.
--}}
@if ($posts === [])
    <column class="w-full px-4">
        <column class="w-full p-5 rounded-2xl bg-theme-surface border border-theme-outline gap-2">
            <text font="sans-bold" class="text-base text-theme-on-surface">{{ $emptyTitle }}</text>
            <text class="text-sm text-theme-on-surface-variant">{{ $emptyText }}</text>
        </column>
    </column>
@else
    <column class="w-full">
        @foreach ($posts as $post)
            @include('native.partials.post-card', ['post' => $post])
            <divider />
        @endforeach
        @if ($older !== null)
            <column class="w-full px-4 py-3">
                <button label="Older posts" variant="secondary" class="w-full" @press="olderPosts" />
            </column>
        @endif
    </column>
@endif

<modal :visible="$picture !== null" @dismiss="closePicture" a11y-label="Picture">
    <column class="w-full h-full bg-black items-center justify-center safe-area">
        @if ($picture)
            <image :src="$picture['url']" fit="contain" :alt="$picture['alt']" class="w-full h-full" />
        @endif
    </column>
</modal>
