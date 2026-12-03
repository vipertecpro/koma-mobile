{{-- The emailed code: the right one gets this phone its first token. --}}
<scroll-view class="w-full h-full bg-theme-background safe-area">
    <column class="w-full px-6 pt-10 pb-8 gap-6">
        @include('native.partials.guest-head', ['kicker' => '確認', 'title' => 'Check your email', 'text' => 'Enter the six-digit code we sent. It proves the address is yours.', 'status' => $status])

        <column class="w-full gap-4">
            <outlined-text-input ref="email" label="Email" native:model.blur="email" keyboard="email" autocapitalize="none" :max-length="255"
                :is-error="isset($fieldErrors['email'])" :supporting="$fieldErrors['email'][0] ?? null" />
            <outlined-text-input ref="code" label="Code" native:model.blur="code" keyboard="number" :max-length="12"
                :is-error="isset($fieldErrors['code'])" :supporting="$fieldErrors['code'][0] ?? 'Codes last an hour. Check spam if it hasn’t arrived.'" @submit="verify" />

            <button ref="verify" label="Verify" size="lg" class="w-full" @press="verify" />
            <button ref="resend" label="Send a new code" variant="secondary" class="w-full" @press="resend" />
        </column>

        <button ref="sign-in" label="Back to sign in" variant="ghost" class="w-full" @press="signIn" />
    </column>
</scroll-view>
