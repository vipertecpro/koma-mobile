{{-- Me: profile, fan card, this phone's settings, account, sign out. --}}
<scroll-view class="w-full h-full bg-theme-background">
    <column class="w-full pt-2 pb-10 gap-6">
        @if ($failure)
            @include('native.partials.failure')
        @else
            @include('native.partials.profile-head', ['profile' => $profile])

            <column class="w-full px-4">
                <button label="Write a post" icon="edit" class="w-full" @press="compose" />
            </column>

            <column class="w-full px-4">
                <list-item
                    headline="Your fan card"
                    supporting="Your 推し, your numbers, and a code friends scan to follow you."
                    leadingIcon="qr"
                    trailingIcon="chevron_right"
                    containerColor="transparent"
                    @press="openCard"
                />
            </column>

            <column class="w-full gap-2">
                <text font="sans-bold" class="px-4 text-sm text-theme-on-surface-variant">YOUR POSTS</text>
                @include('native.partials.posts', [
                    'emptyTitle' => 'Nothing posted yet',
                    'emptyText' => 'Say what you thought of an episode, or share a picture from a pilgrimage.',
                ])
            </column>

            <column class="w-full px-4 gap-2">
                <text font="sans-bold" class="text-sm text-theme-on-surface-variant">ON THIS PHONE</text>
                <column class="w-full rounded-2xl bg-theme-surface border border-theme-outline">
                    <list-item headline="Reminders" supporting="Your 推し’s birthday, and new episode days" leadingIcon="notifications" />
                    <divider />
                    <row class="w-full px-4 py-3 items-center gap-3">
                        <icon :ios="\App\Native\Ui::sf('fingerprint')" :android="\App\Native\Ui::material('fingerprint')" :size="24" class="text-theme-on-surface-variant" />
                        <column class="flex-1">
                            <text class="text-base text-theme-on-surface">App lock</text>
                            <text class="text-sm text-theme-on-surface-variant">{{ $lockOn ? 'Face ID or fingerprint' : 'Off' }}</text>
                        </column>
                        @if ($lockOn)
                            <button :label="$asking ? 'Waiting…' : 'Turn off'" variant="ghost" size="sm" :disabled="$asking" @press="turnLockOff" />
                        @else
                            <button :label="$asking ? 'Waiting…' : 'Turn on'" icon="fingerprint" size="sm" :disabled="$asking" @press="turnLockOn" />
                        @endif
                    </row>
                </column>
                <text class="text-xs text-theme-on-surface-variant">Reminders are set on the phone itself, not sent by a server. Turn them off in your phone’s Settings.</text>
            </column>

            @if ($me)
                <column class="w-full px-4 gap-2">
                    <text font="sans-bold" class="text-sm text-theme-on-surface-variant">ACCOUNT</text>
                    <column class="w-full rounded-2xl bg-theme-surface border border-theme-outline">
                        <list-item
                            headline="Email"
                            :supporting="($me['email'] ?? '').(empty($me['verified_email']) ? ' · Not verified' : '')"
                            leadingIcon="mail"
                        />
                        <divider />
                        <list-item headline="Two-step sign-in" :trailingText="! empty($me['two_factor']) ? 'On' : 'Off'" leadingIcon="lock" />
                    </column>
                    <list-item headline="Settings" supporting="Profile, email, password and security" leadingIcon="settings" trailingIcon="chevron_right" containerColor="transparent" @press="openSettings" />
                </column>
            @endif

            <column class="w-full px-4">
                <button label="Sign out" icon="logout" variant="secondary" class="w-full" @press="signOut" />
            </column>
        @endif
    </column>
</scroll-view>
