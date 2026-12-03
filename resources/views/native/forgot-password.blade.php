{{-- Forgot password: one email field, and the same answer for any address. --}}
<scroll-view class="w-full h-full bg-theme-background safe-area">
    <column class="w-full px-6 pt-10 pb-8 gap-6">
        @include('native.partials.guest-head', ['kicker' => 'パスワード', 'title' => 'Reset your password', 'text' => 'We’ll email a link that lets you choose a new one.', 'status' => $sent])

        <column class="w-full gap-4">
            <outlined-text-input ref="email" label="Email" native:model.blur="email" keyboard="email" autocapitalize="none" :max-length="255"
                :is-error="isset($fieldErrors['email'])" :supporting="$fieldErrors['email'][0] ?? null" @submit="send" />
            <button ref="send" :label="$sent ? 'Send it again' : 'Send the link'" size="lg" class="w-full" @press="send" />
        </column>

        <button ref="sign-in" label="Back to sign in" variant="ghost" class="w-full" @press="signIn" />
    </column>
</scroll-view>
