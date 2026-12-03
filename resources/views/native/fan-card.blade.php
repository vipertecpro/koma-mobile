{{-- The fan card: who, their number, a QR code friends scan, their numbers, their 推し, and the scanner. --}}
@php
    use App\Native\Ui;
    $profile = $card['profile'] ?? [];
    $avatar = Ui::image($profile['avatar_url'] ?? null);
    $name = (string) ($profile['name'] ?? '');
    $module = $modules > 0 ? max(4, intdiv(232, $modules)) : 0;
    $oshi = is_array($card['oshi'] ?? null) ? $card['oshi'] : null;
@endphp
<refreshable @refresh="refresh" class="w-full h-full bg-theme-background">
    @if ($failure)
        @include('native.partials.failure')
    @elseif ($card)
        <column class="w-full p-4 pb-10 gap-5">
            <column class="w-full p-5 rounded-2xl bg-theme-surface border border-theme-outline gap-4 items-center" a11y-label="Your fan card">
                <row class="w-full gap-3 items-center">
                    @if ($avatar)
                        <image :src="$avatar" fit="cover" class="w-[48] h-[48] rounded-full bg-theme-surface-variant" />
                    @else
                        <column class="w-[48] h-[48] rounded-full bg-theme-primary items-center justify-center">
                            <text font="sans-bold" class="text-lg text-theme-on-primary">{{ mb_strtoupper(mb_substr($name ?: '?', 0, 1)) }}</text>
                        </column>
                    @endif
                    <column class="flex-1">
                        <text font="sans-bold" class="text-lg text-theme-on-surface" :max-lines="1">{{ $name }}</text>
                        <text class="text-sm text-theme-on-surface-variant">{{ '@'.($profile['handle'] ?? '') }}{{ ! empty($profile['joined']) ? ' · since '.$profile['joined'] : '' }}</text>
                    </column>
                    <text font="mono" class="text-xs text-theme-accent">{{ $card['number'] ?? '' }}</text>
                </row>

                @if ($qr)
                    {{-- Dark on white whatever the theme: scanners need the contrast. --}}
                    <column class="rounded-xl bg-white" a11y-label="QR code of your profile: {{ $card['url'] }}">
                        @foreach ($qr as $runs)
                            <row>
                                @foreach ($runs as [$dark, $length])
                                    <rect :width="$length * $module" :height="$module" bg="{{ $dark ? '#0a0b0e' : '#ffffff' }}" />
                                @endforeach
                            </row>
                        @endforeach
                    </column>
                    <text class="text-sm text-theme-on-surface-variant text-center">A friend scans this with Koma to open your profile.</text>
                @endif

                <row class="w-full gap-2">
                    @foreach (['watching' => 'Watching', 'completed' => 'Completed', 'stamps' => 'Stamps'] as $key => $label)
                        <column class="flex-1 p-3 rounded-xl bg-theme-surface-variant items-center gap-1" a11y-label="{{ (int) ($card[$key] ?? 0) }} {{ strtolower($label) }}">
                            <text font="sans-bold" class="text-xl text-theme-on-surface">{{ Ui::count((int) ($card[$key] ?? 0)) }}</text>
                            <text class="text-xs text-theme-on-surface-variant">{{ $label }}</text>
                        </column>
                    @endforeach
                </row>
            </column>

            @if ($oshi && ($oshiPath = Ui::path('/characters/', $oshi['slug'] ?? null)))
                <pressable @navigate="$oshiPath" a11y-label="Your 推し, {{ $oshi['name'] ?? '' }}" press-opacity="0.85" class="w-full">
                    <row class="w-full p-4 rounded-2xl bg-theme-surface border border-theme-outline gap-4 items-center">
                        @include('native.partials.portrait', ['character' => $oshi, 'w' => 64, 'h' => 80, 'colour' => $oshi['series']['theme_colour'] ?? null])
                        <column class="flex-1 gap-1">
                            <text font="sans-bold" class="text-xs text-theme-accent">YOUR 推し</text>
                            <text font="sans-bold" class="text-lg text-theme-on-surface" :max-lines="2">{{ $oshi['name'] ?? '' }}</text>
                            <text class="text-sm text-theme-on-surface-variant" :max-lines="1">{{ implode(' · ', array_filter([$oshi['series']['title'] ?? null, is_string($oshi['birthday'] ?? null) ? 'Birthday '.$oshi['birthday'] : null])) }}</text>
                        </column>
                    </row>
                </pressable>
            @endif

            <button :label="$scanning ? 'Scanning…' : 'Scan a friend’s card'" icon="qr" variant="secondary" class="w-full" @press="scan" />
        </column>
    @endif
</refreshable>
