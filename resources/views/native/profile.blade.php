{{-- Another fan: who they are, follow, and their posts. --}}
<refreshable @refresh="refresh" class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @elseif ($profile)
        <column class="w-full pt-4 pb-10 gap-4">
            @include('native.partials.profile-head', ['profile' => $profile])
            <column class="w-full px-4 gap-3">
                @if ($following)
                    <button label="Following" icon="check" variant="secondary" class="w-full" a11y-hint="Tap to unfollow" :disabled="$busy" @press="unfollow" />
                @else
                    <button label="Follow" class="w-full" :disabled="$busy" @press="follow" />
                @endif
                <row class="w-full gap-2">
                    <button ref="message" label="Message" icon="mail" variant="secondary" size="sm" class="flex-1" @press="message" />
                    <button ref="watchlist" label="Watchlist" variant="secondary" size="sm" class="flex-1" @press="openWatchlist" />
                    <button ref="card" label="Fan card" icon="qr" variant="secondary" size="sm" class="flex-1" @press="openCard" />
                </row>
                @if (! empty($profile['favourite_genres']))
                    <row class="w-full gap-2 flex-wrap">
                        @foreach ($profile['favourite_genres'] as $genre)
                            <row class="px-3 py-1 rounded-full bg-theme-surface-variant">
                                <text class="text-xs text-theme-on-surface-variant">{{ $genre }}</text>
                            </row>
                        @endforeach
                    </row>
                @endif
            </column>
            <divider />
            <column class="w-full gap-2">
                @include('native.partials.section-head', ['title' => 'Posts'])
                @include('native.partials.posts', [
                    'emptyTitle' => 'No posts yet',
                    'emptyText' => ($profile['name'] ?? 'They')." hasn't posted anything yet.",
                ])
            </column>
        </column>
    @endif
</refreshable>
