{{-- A QR code drawn as rows of rectangles (EDGE can't show an SVG). Dark on white whatever the theme: scanners need the contrast. Needs: $qr (Qr::rows), $module (points per module), $label. --}}
<column class="rounded-xl bg-white" a11y-label="{{ $label }}">
    @foreach ($qr as $runs)
        <row>
            @foreach ($runs as [$dark, $length])
                <rect :width="$length * $module" :height="$module" bg="{{ $dark ? '#0a0b0e' : '#ffffff' }}" />
            @endforeach
        </row>
    @endforeach
</column>
