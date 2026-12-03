{{-- Shown when the app lock is on and the fan stepped away, or the app has just been opened. --}}
<column class="w-full h-full bg-theme-background safe-area px-6 items-center justify-center gap-6">
    @include('native.partials.wordmark')

    <column class="w-[84] h-[84] rounded-2xl bg-theme-primary items-center justify-center">
        <text class="text-[40] font-bold text-theme-on-primary">鍵</text>
    </column>

    <column class="w-full items-center gap-2">
        <text class="text-2xl font-bold text-theme-on-background text-center">Koma is locked</text>
        <text class="text-base text-theme-on-surface-variant text-center">Unlock with your face, fingerprint or passcode.</text>
    </column>

    <button
        :label="$asking ? 'Waiting for your phone…' : 'Unlock'"
        icon="fingerprint"
        size="lg"
        class="w-full"
        :disabled="$asking"
        @press="ask"
    />

    @if ($failed)
        <text class="text-sm text-theme-destructive text-center">That didn't match. Try again.</text>
    @endif
</column>
