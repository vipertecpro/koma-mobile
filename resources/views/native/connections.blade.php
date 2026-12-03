{{-- Followers or following: one fan per row, and more as the list ends. --}}
<column class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @elseif ($people === [])
        <column class="w-full px-4 pt-6">
            @include('native.partials.notice', [
                'icon' => 'people',
                'title' => $direction === 'following' ? 'Not following anyone yet' : 'No followers yet',
                'text' => $direction === 'following' ? '@'.$handle.' hasn’t followed anyone yet.' : 'Nobody follows @'.$handle.' yet.',
            ])
        </column>
    @else
        <list on-end-reached="more" :end-reached-buffer="6" class="w-full h-full">
            @foreach ($people as $person)
                @include('native.partials.person-row', ['person' => $person])
            @endforeach
            @if ($next !== null)
                <column class="w-full px-4 py-4">
                    <button label="More" variant="secondary" class="w-full" @press="more" />
                </column>
            @endif
        </list>
    @endif
</column>
