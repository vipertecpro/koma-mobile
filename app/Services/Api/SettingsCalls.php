<?php

namespace App\Services\Api;

use App\Exceptions\Api\ApiFailed;

/**
 * Settings (email, password, two-step, devices, browsers) and other fans' watchlists and cards.
 * Every write here counts against `account-changes`, 6 a minute and 30 an hour.
 *
 * Secrets come back once: the two-step secret from enable, recovery codes from confirm and
 * regenerate. The app shows them and never stores them.
 */
trait SettingsCalls
{
    /**
     * `PUT /me/email`: the new address waits as pending until its code comes back; every other
     * phone and browser is signed out, this one stays.
     *
     * @return array{email: string|null, pending_email: string|null}
     */
    public function changeEmail(string $email, #[\SensitiveParameter] string $password): array
    {
        $body = $this->json(fn () => $this->authorized()->put('/api/v1/me/email', ['email' => $email, 'password' => $password]), 'account-changes');

        return ['email' => $this->stringOrNull($body, 'email'), 'pending_email' => $this->stringOrNull($body, 'pending_email')];
    }

    /**
     * `PUT /me/password`: every token is revoked, this one too, and a new one comes back to swap
     * in. A double tap gets 409.
     */
    public function changePassword(#[\SensitiveParameter] string $current, #[\SensitiveParameter] string $password): string
    {
        $body = $this->json(fn () => $this->authorized()->put('/api/v1/me/password', [
            'current_password' => $current,
            'password' => $password,
            'password_confirmation' => $password,
        ]), 'account-changes');

        if (! is_string($body['token'] ?? null) || $body['token'] === '') {
            throw new ApiFailed('bad_payload', 200);
        }

        return $body['token'];
    }

    /**
     * `GET /me/security`: whether two-step is on, how many recovery codes are left, whether this
     * phone has a setup waiting, and the phones and browsers signed in.
     *
     * @return array{two_factor: bool, recovery_codes_left: int, setup_pending: bool, devices: list<array<string, mixed>>, browsers: list<array<string, mixed>>}
     */
    public function security(): array
    {
        $body = $this->json(fn () => $this->authorized()->get('/api/v1/me/security'));

        return [
            'two_factor' => (bool) ($body['two_factor'] ?? false),
            'recovery_codes_left' => (int) ($body['recovery_codes_left'] ?? 0),
            'setup_pending' => (bool) ($body['setup_pending'] ?? false),
            'devices' => array_values(array_filter(
                $this->records($body, 'devices'),
                fn (array $device) => is_int($device['id'] ?? null) && is_string($device['name'] ?? null),
            )),
            'browsers' => is_array($body['browsers'] ?? null) ? $this->records($body, 'browsers') : [],
        ];
    }

    /**
     * `POST /me/two-factor`: starts setup for this phone's token. Only the otpauth link and the
     * secret are kept; the server's SVG can't be drawn by EDGE, so the QR code is drawn on the
     * phone from the link.
     *
     * @return array{secret: string, otpauth_url: string}
     */
    public function startTwoFactor(#[\SensitiveParameter] string $password): array
    {
        $body = $this->json(fn () => $this->authorized()->post('/api/v1/me/two-factor', ['password' => $password]), 'account-changes');
        $secret = $this->stringOrNull($body, 'secret');
        $url = $this->stringOrNull($body, 'otpauth_url');

        if ($secret === null || $url === null || ! str_starts_with($url, 'otpauth://')) {
            throw new ApiFailed('bad_payload', 201);
        }

        return ['secret' => $secret, 'otpauth_url' => $url];
    }

    /** @return list<string> The recovery codes, shown this once. */
    public function confirmTwoFactor(#[\SensitiveParameter] string $code): array
    {
        return $this->codes($this->json(fn () => $this->authorized()->post('/api/v1/me/two-factor/confirmation', ['code' => $code]), 'account-changes'));
    }

    public function disableTwoFactor(#[\SensitiveParameter] string $password): void
    {
        $this->send(fn () => $this->authorized()->delete('/api/v1/me/two-factor', ['password' => $password]), 'account-changes');
    }

    /** @return list<string> A new set of recovery codes; the old ones stop working. */
    public function newRecoveryCodes(#[\SensitiveParameter] string $password): array
    {
        return $this->codes($this->json(fn () => $this->authorized()->post('/api/v1/me/recovery-codes', ['password' => $password]), 'account-changes'));
    }

    /** Signs one of the fan's phones out. Another fan's id is a 404. */
    public function signOutDevice(int $id): void
    {
        $this->send(fn () => $this->authorized()->delete("/api/v1/me/devices/{$id}"), 'account-changes');
    }

    public function signOutBrowsers(#[\SensitiveParameter] string $password): void
    {
        $this->send(fn () => $this->authorized()->delete('/api/v1/me/browser-sessions', ['password' => $password]), 'account-changes');
    }

    /**
     * `GET /users/{handle}/watchlist`: fifty lines at a time. A banned fan's is a 404.
     *
     * @return array{data: list<array{series: array<string, mixed>, status: string, progress: int, score: int|null}>, next: string|null}
     */
    public function watchlist(string $handle, ?string $before = null): array
    {
        $body = $this->json(fn () => $this->authorized()->get($this->userPath($handle, 'watchlist'), array_filter(['before' => $before])));
        $lines = [];

        foreach ($this->records($body, 'data') as $line) {
            if (! is_array($line['series'] ?? null) || ! is_string($line['series']['slug'] ?? null)) {
                continue;
            }
            $lines[] = [
                'series' => $line['series'],
                'status' => is_string($line['status'] ?? null) ? $line['status'] : 'planned',
                'progress' => (int) ($line['progress'] ?? 0),
                'score' => is_numeric($line['score'] ?? null) ? (int) $line['score'] : null,
            ];
        }

        return ['data' => $lines, 'next' => $this->stringOrNull($body, 'next')];
    }

    /** @return array<string, mixed> Another fan's card, as `GET /me/card` sends the fan's own. */
    public function userCard(string $handle): array
    {
        return $this->expectArray($this->json(fn () => $this->authorized()->get($this->userPath($handle, 'card'))), 'card');
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<string>
     */
    private function codes(array $body): array
    {
        $codes = array_values(array_filter(is_array($body['recovery_codes'] ?? null) ? $body['recovery_codes'] : [], 'is_string'));

        if ($codes === []) {
            throw new ApiFailed('bad_payload', 200);
        }

        return $codes;
    }
}
