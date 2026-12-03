{{-- Join Koma: the API emails a code; the next screen takes it. --}}
<scroll-view class="w-full h-full bg-theme-background safe-area">
    <column class="w-full px-6 pt-10 pb-8 gap-6">
        @include('native.partials.guest-head', ['kicker' => 'ようこそ', 'title' => 'Join Koma', 'text' => 'Track what you watch, collect your 推し, and talk episodes without spoilers.'])

        <column class="w-full gap-4">
            <outlined-text-input ref="name" label="Name" native:model.blur="name" :max-length="60"
                :is-error="isset($fieldErrors['name'])" :supporting="$fieldErrors['name'][0] ?? 'How you appear to other fans. Any script works.'" />
            <outlined-text-input ref="handle" label="Handle" native:model.blur="handle" autocapitalize="none" :max-length="30"
                :is-error="isset($fieldErrors['handle'])" :supporting="$fieldErrors['handle'][0] ?? 'Your @name: 3 to 30 of a–z, 0–9, _ and .'" />
            <outlined-text-input ref="email" label="Email" native:model.blur="email" keyboard="email" autocapitalize="none" :max-length="255"
                :is-error="isset($fieldErrors['email'])" :supporting="$fieldErrors['email'][0] ?? 'Never shown to anyone. We send a code to it.'" />
            <outlined-text-input ref="password" label="Password" native:model.blur="password" secure autocapitalize="none" :max-length="255"
                :is-error="isset($fieldErrors['password'])" :supporting="$fieldErrors['password'][0] ?? 'At least 8 characters.'" @submit="join" />

            <button ref="join" label="Join" size="lg" class="w-full" @press="join" />
        </column>

        <button ref="sign-in" label="Already on Koma? Sign in" variant="ghost" class="w-full" @press="signIn" />
    </column>
</scroll-view>
