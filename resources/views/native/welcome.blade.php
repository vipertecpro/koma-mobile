{{-- The welcome steps: prove the email if needed, then name and handle, then genres. --}}
<scroll-view class="w-full h-full bg-theme-background safe-area">
    <column class="w-full px-6 pt-10 pb-8 gap-6">
        @if ($failure)
            @include('native.partials.failure')
        @elseif ($step === 'verify')
            @include('native.partials.guest-head', ['kicker' => '確認', 'title' => 'Check your email', 'text' => 'Enter the code we sent to '.($pendingEmail ?? $email ?? 'your email').'.'])
            <outlined-text-input ref="code" label="Code" native:model.blur="code" keyboard="number" :max-length="10"
                :is-error="isset($fieldErrors['code'])" :supporting="$fieldErrors['code'][0] ?? 'Codes last an hour.'" @submit="verify" />
            <button ref="verify" label="Verify" size="lg" class="w-full" @press="verify" />
            <button ref="resend" label="Send a new code" variant="secondary" class="w-full" @press="resend" />
        @elseif ($step === 'profile')
            @include('native.partials.guest-head', ['kicker' => 'ステップ 1 / 2', 'title' => 'Who are you?', 'text' => 'This is how other fans see you. You can change it any time in Settings.'])
            <column class="w-full gap-4">
                <outlined-text-input ref="name" label="Name" native:model.blur="name" :max-length="60"
                    :is-error="isset($fieldErrors['name'])" :supporting="$fieldErrors['name'][0] ?? null" />
                <outlined-text-input ref="handle" label="Handle" native:model.blur="handle" autocapitalize="none" :max-length="30"
                    :is-error="isset($fieldErrors['handle'])" :supporting="$fieldErrors['handle'][0] ?? '3 to 30 of a–z, 0–9, _ and .'" />
                <outlined-text-input ref="pronouns" label="Pronouns (optional)" native:model.blur="pronouns" autocapitalize="none" :max-length="30"
                    :is-error="isset($fieldErrors['pronouns'])" :supporting="$fieldErrors['pronouns'][0] ?? null" />
                <outlined-text-input ref="bio" label="Bio (optional)" native:model.blur="bio" multiline :max-length="160"
                    :is-error="isset($fieldErrors['bio'])" :supporting="$fieldErrors['bio'][0] ?? 'Up to 160 characters.'" />
                <button ref="save-profile" label="Next" size="lg" class="w-full" @press="saveProfile" />
            </column>
        @else
            @include('native.partials.guest-head', ['kicker' => 'ステップ 2 / 2', 'title' => 'What do you watch?', 'text' => 'Pick up to twelve genres. Home starts from these; skip it if you like.'])
            <column class="w-full gap-2">
                @foreach ($genres as $index => $genre)
                    @php $on = in_array($index, $picked, true); @endphp
                    <pressable @press="toggleGenre({{ (int) $index }})" a11y-label="{{ $genre }}{{ $on ? ', chosen' : '' }}" press-opacity="0.85"
                        class="w-full px-4 py-3 rounded-lg border {{ $on ? 'bg-theme-primary border-theme-primary' : 'bg-theme-surface border-theme-outline' }}">
                        <row class="w-full items-center gap-3">
                            <text class="flex-1 text-base {{ $on ? 'text-theme-on-primary' : 'text-theme-on-surface' }}">{{ $genre }}</text>
                            @if ($on)
                                <icon :ios="\App\Native\Ui::sf('check')" :android="\App\Native\Ui::material('check')" :size="18" class="text-theme-on-primary" />
                            @endif
                        </row>
                    </pressable>
                @endforeach
            </column>
            @if (isset($fieldErrors['genres']))
                <text class="text-sm text-theme-error">{{ $fieldErrors['genres'][0] }}</text>
            @endif
            <button ref="finish" :label="$picked === [] ? 'Skip and finish' : 'Finish'" size="lg" class="w-full" @press="saveInterests" />
        @endif

        <button ref="sign-out" label="Sign out" variant="ghost" class="w-full" @press="signOut" />
    </column>
</scroll-view>
