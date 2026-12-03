{{-- Edit profile: the website's /settings/profile form. --}}
<scroll-view class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @else
        <column class="w-full p-4 pb-10 gap-4">
            <outlined-text-input ref="name" label="Name" native:model.blur="name" :max-length="60"
                :is-error="isset($fieldErrors['name'])" :supporting="$fieldErrors['name'][0] ?? null" />
            <outlined-text-input ref="handle" label="Handle" native:model.blur="handle" autocapitalize="none" :max-length="30"
                :is-error="isset($fieldErrors['handle'])" :supporting="$fieldErrors['handle'][0] ?? 'Changing it changes your profile’s address.'" />
            <outlined-text-input ref="pronouns" label="Pronouns" native:model.blur="pronouns" autocapitalize="none" :max-length="30"
                :is-error="isset($fieldErrors['pronouns'])" :supporting="$fieldErrors['pronouns'][0] ?? null" />
            <outlined-text-input ref="bio" label="Bio" native:model.blur="bio" multiline :min-lines="3" :max-lines="6" :max-length="160"
                :is-error="isset($fieldErrors['bio'])" :supporting="$fieldErrors['bio'][0] ?? 'Up to 160 characters.'" />
            <outlined-text-input ref="links" label="Links" native:model.blur="links" multiline :min-lines="2" :max-lines="5" autocapitalize="none" :max-length="900"
                :is-error="isset($fieldErrors['links'])" :supporting="$fieldErrors['links'][0] ?? 'One https address per line.'" />

            @if ($hasAvatar || $hasCover)
                <column class="w-full rounded-2xl bg-theme-surface border border-theme-outline p-2 gap-1">
                    @if ($hasAvatar)
                        <toggle label="Remove my photo" :value="$removeAvatar" @change="toggleRemoveAvatar" />
                    @endif
                    @if ($hasCover)
                        <toggle label="Remove my cover picture" :value="$removeCover" @change="toggleRemoveCover" />
                    @endif
                </column>
            @endif
            <text class="text-xs text-theme-on-surface-variant">New photos are chosen on the website for now.</text>

            <button ref="save" label="Save" size="lg" class="w-full" @press="save" />
        </column>
    @endif
</scroll-view>
