{{-- Security: two-step sign-in, recovery codes, phones and browsers. Secrets show once and never again. --}}
@php
    use App\Native\Ui;
    $module = $modules > 0 ? max(4, intdiv(232, $modules)) : 0;
@endphp
<refreshable @refresh="refresh" class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @elseif ($security)
        <column class="w-full p-4 pb-10 gap-5">
            <outlined-text-input ref="password" label="Current password" native:model.blur="password" secure autocapitalize="none"
                :is-error="isset($fieldErrors['password'])" :supporting="$fieldErrors['password'][0] ?? 'Changes below ask for it.'" />

            {{-- Two-step sign-in --}}
            <column class="w-full p-4 rounded-2xl bg-theme-surface border border-theme-outline gap-3">
                <row class="items-center gap-3">
                    <icon :ios="Ui::sf('shield')" :android="Ui::material('shield')" :size="20" class="text-theme-accent" />
                    <text font="sans-bold" class="flex-1 text-lg text-theme-on-surface">Two-step sign-in</text>
                    <text class="text-sm text-theme-on-surface-variant">{{ $security['two_factor'] ? 'On' : 'Off' }}</text>
                </row>

                @if ($setup)
                    <text class="text-base text-theme-on-surface">Scan this with your authenticator app, or type the key. Then enter the code it shows.</text>
                    @if ($qr)
                        <column class="w-full items-center">
                            @include('native.partials.qr', ['label' => 'QR code for your authenticator app'])
                        </column>
                    @endif
                    <text font="mono" class="text-sm text-theme-on-surface">{{ trim(chunk_split($setup['secret'], 4, ' ')) }}</text>
                    <outlined-text-input ref="code" label="Code from the app" native:model.blur="code" keyboard="number" :max-length="10"
                        :is-error="isset($fieldErrors['code'])" :supporting="$fieldErrors['code'][0] ?? 'Codes change every 30 seconds.'" @submit="confirmTwoFactor" />
                    <button ref="confirm-two-factor" label="Turn on" class="w-full" @press="confirmTwoFactor" />
                    <button label="Cancel" variant="ghost" class="w-full" @press="cancelSetup" />
                @elseif ($security['two_factor'])
                    <text class="text-sm text-theme-on-surface-variant">{{ $security['recovery_codes_left'] }} recovery {{ Ui::plural('code', $security['recovery_codes_left']) }} left.</text>
                    <button ref="new-codes" label="New recovery codes" variant="secondary" class="w-full" @press="newCodes" />
                    <button ref="disable-two-factor" label="Turn off" variant="ghost" class="w-full" @press="disableTwoFactor" />
                @else
                    <text class="text-base text-theme-on-surface-variant">Signing in asks for a code from an authenticator app as well as your password.</text>
                    <button ref="start-two-factor" label="Set up" class="w-full" @press="startTwoFactor" />
                @endif

                @if ($codes)
                    <column class="w-full p-3 rounded-lg bg-theme-surface-variant gap-2" a11y-label="Recovery codes">
                        <text font="sans-bold" class="text-sm text-theme-on-surface">Save these recovery codes now. Each signs you in once if you lose your phone, and they won’t be shown again.</text>
                        @foreach ($codes as $recovery)
                            <text font="mono" class="text-base text-theme-on-surface">{{ $recovery }}</text>
                        @endforeach
                    </column>
                @endif
            </column>

            {{-- Phones --}}
            <column class="w-full gap-2">
                <text font="sans-bold" class="text-sm text-theme-on-surface-variant">PHONES</text>
                <column class="w-full rounded-2xl bg-theme-surface border border-theme-outline">
                    @forelse ($security['devices'] as $index => $device)
                        @if ($index > 0)
                            <divider />
                        @endif
                        <row class="w-full px-4 py-3 gap-3 items-center">
                            <column class="flex-1 gap-1">
                                <text font="sans-semibold" class="text-base text-theme-on-surface" :max-lines="1">{{ $device['name'] }}</text>
                                <text class="text-sm text-theme-on-surface-variant">{{ ! empty($device['current']) ? 'This phone' : 'Last used '.Ui::ago($device['last_used'] ?? null) }}</text>
                            </column>
                            @if (empty($device['current']))
                                <button label="Sign out" variant="ghost" size="sm" a11y-label="Sign out {{ $device['name'] }}" @press="askSignOutDevice({{ (int) $index }})" />
                            @endif
                        </row>
                    @empty
                        <text class="p-4 text-sm text-theme-on-surface-variant">No phones are signed in.</text>
                    @endforelse
                </column>
            </column>

            {{-- Browsers --}}
            <column class="w-full gap-2">
                <text font="sans-bold" class="text-sm text-theme-on-surface-variant">BROWSERS</text>
                <column class="w-full p-4 rounded-2xl bg-theme-surface border border-theme-outline gap-3">
                    <text class="text-base text-theme-on-surface">{{ count($security['browsers']) === 0 ? 'No browser is signed in.' : count($security['browsers']).' '.Ui::plural('browser', count($security['browsers'])).' signed in to the website.' }}</text>
                    @if ($security['browsers'] !== [])
                        <button ref="sign-out-browsers" label="Sign out of every browser" variant="secondary" class="w-full" @press="signOutBrowsers" />
                    @endif
                </column>
            </column>
        </column>
    @endif
</refreshable>
