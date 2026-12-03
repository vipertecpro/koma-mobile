{{-- Change email: pending until the code sent to the new address comes back. --}}
<scroll-view class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @else
        <column class="w-full p-4 pb-10 gap-4">
            <column class="w-full p-4 rounded-2xl bg-theme-surface border border-theme-outline gap-1">
                <text class="text-sm text-theme-on-surface-variant">You sign in with</text>
                <text font="sans-semibold" class="text-base text-theme-on-surface">{{ $email ?? '—' }}</text>
            </column>

            @if ($pendingEmail)
                <column class="w-full p-4 rounded-2xl bg-theme-surface-variant gap-3">
                    <text class="text-base text-theme-on-surface">Waiting for the code sent to {{ $pendingEmail }}. Until then you keep signing in with the old address.</text>
                    <outlined-text-input ref="code" label="Code" native:model.blur="code" keyboard="number" :max-length="10"
                        :is-error="isset($fieldErrors['code'])" :supporting="$fieldErrors['code'][0] ?? null" @submit="verify" />
                    <button ref="verify" label="Confirm the new address" class="w-full" @press="verify" />
                    <button ref="resend" label="Send a new code" variant="ghost" class="w-full" @press="resend" />
                </column>
            @endif

            <text font="sans-bold" class="text-sm text-theme-on-surface-variant">CHANGE IT</text>
            <outlined-text-input ref="new-email" label="New email" native:model.blur="newEmail" keyboard="email" autocapitalize="none" :max-length="255"
                :is-error="isset($fieldErrors['email'])" :supporting="$fieldErrors['email'][0] ?? null" />
            <outlined-text-input ref="password" label="Current password" native:model.blur="password" secure autocapitalize="none"
                :is-error="isset($fieldErrors['password'])" :supporting="$fieldErrors['password'][0] ?? 'Your other devices and browsers will be signed out.'" @submit="change" />
            <button ref="change" label="Send a code to the new address" class="w-full" @press="change" />
        </column>
    @endif
</scroll-view>
