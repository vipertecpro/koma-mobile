{{-- Settings: one row per page. --}}
<scroll-view class="w-full h-full bg-theme-background">
    <column class="w-full p-4 gap-4">
        <column class="w-full rounded-2xl bg-theme-surface border border-theme-outline">
            @foreach ($pages as $index => $page)
                @if ($index > 0)
                    <divider />
                @endif
                <list-item :headline="$page['label']" :supporting="$page['text']" :leadingIcon="$page['icon']" trailingIcon="chevron_right"
                    containerColor="transparent" @press="open({{ (int) $index }})" />
            @endforeach
        </column>
    </column>
</scroll-view>
