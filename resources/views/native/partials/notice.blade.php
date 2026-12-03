{{--
    A card that says something is missing and what to do about it.
    Needs: $icon, $title, $text; optional $action (label) and $press (component method), $facts.
--}}
<column class="w-full p-5 rounded-2xl bg-theme-surface border border-theme-outline gap-3">
    <row class="items-center gap-3">
        <icon :ios="\App\Native\Ui::sf($icon)" :android="\App\Native\Ui::material($icon)" :size="22" class="text-theme-accent" />
        <text font="sans-bold" class="text-lg text-theme-on-surface">{{ $title }}</text>
    </row>
    <text class="text-base text-theme-on-surface-variant">{{ $text }}</text>
    @isset($facts)
        <text class="text-xs text-theme-on-surface-variant">{{ $facts }}</text>
    @endisset
    @isset($action)
        <button :label="$action" :variant="$variant ?? 'primary'" class="w-full" @press="{{ $press }}" />
    @endisset
</column>
