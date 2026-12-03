<?php

namespace App\NativeComponents;

use App\Native\Qr;
use App\Native\Screen;
use App\Services\KomaApi;
use Illuminate\View\View;
use Native\Mobile\Attributes\On;
use Native\Mobile\Events\Scanner\CodeScanned;
use Native\Mobile\Facades\Scanner;

/**
 * The fan's own card, to show at a convention: their 推し, their numbers, and a QR code of their
 * profile that a friend scans with this same screen to open it.
 *
 * Only a Koma profile address on Koma's own server opens anything; any other code is turned away,
 * so a sticker over someone's card can't send the fan to a look-alike site.
 */
class FanCard extends Screen
{
    /** @var array<string, mixed> */
    public array $card = [];

    public bool $scanning = false;

    /** Whose card: null for the fan's own (/me/card), or another fan's handle (/@handle/card). */
    public ?string $handle = null;

    public function mount(): void
    {
        $handle = $this->param('handle');
        $this->handle = is_string($handle) && $handle !== session('koma.handle') ? $handle : null;

        $this->card = $this->load(fn () => $this->handle === null ? $this->koma()->card() : $this->koma()->userCard($this->handle)) ?? $this->card;
    }

    protected function missingMessage(): string
    {
        return "There's no fan called @{$this->handle} on Koma.";
    }

    public function refresh(): void
    {
        $this->mount();
    }

    public function navTitle(): string
    {
        return $this->handle === null ? 'Fan card' : '@'.$this->handle;
    }

    public function scan(): void
    {
        if ($this->handle !== null) {
            return;
        }

        $this->scanning = true;

        Scanner::scan()
            ->prompt("Point at a friend's Koma fan card")
            ->formats(['qr'])
            ->id('fan-card');
    }

    #[On(CodeScanned::class)]
    public function scanned($data = null, $format = null, $id = null): void
    {
        if ($id !== 'fan-card' || ! $this->scanning) {
            return;
        }

        $this->scanning = false;
        $handle = self::handleFrom($data);

        if ($handle === null) {
            $this->say("That isn't a Koma fan card.");

            return;
        }

        $this->navigate($handle === session('koma.handle') ? '/me' : '/@'.$handle);
    }

    /**
     * The handle in a fan card's code: https, the Koma website's host and port, and a path of /@handle or
     * /@handle/card. Anything else is null.
     */
    public static function handleFrom(mixed $data): ?string
    {
        if (! is_string($data) || strlen($data) > 300) {
            return null;
        }

        $code = parse_url(trim($data));
        $koma = parse_url((string) config('koma.web.url'));

        if (! is_array($code) || ! is_array($koma)
            || ($code['scheme'] ?? null) !== 'https'
            || strtolower($code['host'] ?? '') !== strtolower($koma['host'] ?? '')
            || ($code['port'] ?? null) !== ($koma['port'] ?? null)
            || isset($code['user']) || isset($code['pass'])
            || preg_match('#^/@('.KomaApi::HANDLE.')(/card)?/?$#', $code['path'] ?? '', $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    public function render(): View
    {
        $url = is_string($this->card['url'] ?? null) ? $this->card['url'] : null;
        $rows = $url !== null && self::handleFrom($url) !== null ? Qr::rows($url) : [];

        return view('native.fan-card', ['qr' => $rows, 'modules' => Qr::width($rows)]);
    }
}
