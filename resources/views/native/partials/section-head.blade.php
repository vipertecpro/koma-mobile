{{-- A section's title, with an optional note on the right. Needs: $title; optional $aside. --}}
<row class="w-full px-4 items-center">
    <text font="sans-bold" class="flex-1 text-lg text-theme-on-background">{{ $title }}</text>
    @isset($aside)
        <text class="text-sm text-theme-muted">{{ $aside }}</text>
    @endisset
</row>
