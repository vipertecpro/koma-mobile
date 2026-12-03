{{-- A new password, from the emailed link. Every phone and browser signs out afterwards. --}}
<scroll-view class="w-full h-full bg-theme-background safe-area">
    <column class="w-full px-6 pt-10 pb-8 gap-6">
        @include('native.partials.guest-head', ['kicker' => 'パスワード', 'title' => 'Choose a new password', 'text' => 'Afterwards you’ll be signed out everywhere, so sign in again with the new one.'])

        <column class="w-full gap-4">
            <outlined-text-input ref="email" label="Email" native:model.blur="email" keyboard="email" autocapitalize="none" :max-length="255"
                :is-error="isset($fieldErrors['email'])" :supporting="$fieldErrors['email'][0] ?? null" />
            <outlined-text-input ref="password" label="New password" native:model.blur="password" secure autocapitalize="none" :max-length="255"
                :is-error="isset($fieldErrors['password'])" :supporting="$fieldErrors['password'][0] ?? 'At least 8 characters.'" @submit="reset" />
            <button ref="reset" label="Save the new password" size="lg" class="w-full" @press="reset" />
        </column>

        <button ref="forgot" label="The link expired? Get a new one" variant="ghost" class="w-full" @press="forgot" />
    </column>
</scroll-view>
