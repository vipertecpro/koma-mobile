{{-- Sign in: email, password, and the authenticator code once the API asks for it. --}}
<scroll-view class="w-full h-full bg-theme-background safe-area">
    <column class="w-full px-6 pt-10 pb-8 gap-6">
        @include('native.partials.wordmark')

        <column class="w-full gap-2">
            <text font="sans-bold" class="text-[13] text-theme-accent">おかえり</text>
            <text font="sans-bold" class="text-[32] text-theme-on-background">Sign in</text>
            <text class="text-base text-theme-on-surface-variant">Welcome back. Pick up where you left off.</text>
        </column>

        @if ($status)
            <row class="w-full p-3 rounded-lg bg-theme-surface-variant">
                <text class="text-sm text-theme-on-surface">{{ $status }}</text>
            </row>
        @endif

        @if ($finishOnWeb)
            <column class="w-full p-3 rounded-lg bg-theme-surface-variant gap-1" a11y-label="{{ $finishOnWeb['message'] }} {{ $finishOnWeb['url'] }}">
                <text class="text-sm text-theme-on-surface">{{ $finishOnWeb['message'] }}</text>
                <text font="sans-bold" class="text-sm text-theme-accent">{{ $finishOnWeb['url'] }}</text>
            </column>
        @endif

        <column class="w-full gap-4">
            <outlined-text-input
                ref="email"
                label="Email"
                native:model.blur="email"
                keyboard="email"
                autocapitalize="none"
                :max-length="255"
                :is-error="isset($fieldErrors['email'])"
                :supporting="$fieldErrors['email'][0] ?? null"
            />

            <outlined-text-input
                ref="password"
                label="Password"
                native:model.blur="password"
                secure
                autocapitalize="none"
                :is-error="isset($fieldErrors['password'])"
                :supporting="$fieldErrors['password'][0] ?? null"
                @submit="signIn"
            />

            @if ($askForCode)
                <outlined-text-input
                    ref="code"
                    label="Authenticator code"
                    native:model.blur="code"
                    keyboard="number"
                    :max-length="7"
                    :is-error="isset($fieldErrors['code'])"
                    :supporting="$fieldErrors['code'][0] ?? 'Two-step sign-in is on for this account. Enter the six-digit code from your authenticator app.'"
                    @submit="signIn"
                />
            @endif

            <button ref="sign-in" label="Sign in" size="lg" class="w-full" @press="signIn" />
        </column>

        <column class="w-full gap-1">
            <text class="text-sm text-theme-on-surface-variant">New to Koma? Join on the web first, then sign in here.</text>
            <text class="text-xs text-theme-on-surface-variant">Server {{ $server }}</text>
        </column>
    </column>
</scroll-view>
