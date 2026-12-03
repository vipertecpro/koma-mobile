{{-- The top of a screen before signing in: the wordmark, a Japanese kicker and a title. Needs: $kicker, $title, $text; optional $status. --}}
@include('native.partials.wordmark')

<column class="w-full gap-2">
    <text font="sans-bold" class="text-[13] text-theme-accent">{{ $kicker }}</text>
    <text font="sans-bold" class="text-[32] text-theme-on-background">{{ $title }}</text>
    <text class="text-base text-theme-on-surface-variant">{{ $text }}</text>
</column>

@if (! empty($status))
    <row class="w-full p-3 rounded-lg bg-theme-surface-variant" a11y-label="{{ $status }}">
        <text class="text-sm text-theme-on-surface">{{ $status }}</text>
    </row>
@endif
