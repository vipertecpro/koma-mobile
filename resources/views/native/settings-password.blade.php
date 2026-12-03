{{-- Change password: this phone gets a new token; everything else signs out. --}}
<scroll-view class="w-full h-full bg-theme-background">
    <column class="w-full p-4 pb-10 gap-4">
        <outlined-text-input ref="current" label="Current password" native:model.blur="current" secure autocapitalize="none"
            :is-error="isset($fieldErrors['current_password'])" :supporting="$fieldErrors['current_password'][0] ?? null" />
        <outlined-text-input ref="password" label="New password" native:model.blur="password" secure autocapitalize="none" :max-length="255"
            :is-error="isset($fieldErrors['password'])" :supporting="$fieldErrors['password'][0] ?? 'At least 8 characters. Your other devices and browsers will be signed out.'" @submit="save" />
        <button ref="save" :label="$saving ? 'Saving…' : 'Change password'" :disabled="$saving" size="lg" class="w-full" @press="save" />
    </column>
</scroll-view>
