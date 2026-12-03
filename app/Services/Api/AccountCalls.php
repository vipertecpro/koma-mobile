<?php

namespace App\Services\Api;

use App\Exceptions\Api\ApiFailed;

/**
 * Joining, proving an email, resetting a password and the welcome steps (docs/24-the-api.md in
 * the server). Used by KomaApi, whose private helpers these call.
 *
 * Joining, asking for a code and asking for a reset link answer the same for any address, so
 * the app says the same sentence whatever happened and never learns which emails are on Koma.
 * Before signing in the API counts these per address, outside the token backstop, so each has
 * its own guest bucket here.
 */
trait AccountCalls
{
    /** Guest buckets: counted per address before there is a token, so the backstop never holds them. */
    public const GUEST_BUCKETS = ['join', 'guest-verify', 'guest-verify-resend', 'forgot', 'password-resets'];

    /** `POST /accounts`: always 202 with the same sentence, and never a token. */
    public function join(string $name, string $handle, string $email, #[\SensitiveParameter] string $password): string
    {
        $body = $this->json(fn () => $this->request()->post('/api/v1/accounts', [
            'name' => $name,
            'handle' => $handle,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $password,
        ]), 'join');

        return $this->stringOrNull($body, 'message') ?? 'Check your email for a six-digit code.';
    }

    /**
     * `POST /accounts/verification`: the emailed code for the first token. A wrong code and an
     * unknown address give the same 422 on "code".
     *
     * @return array{token: string, user: array<string, mixed>, step: string}
     */
    public function verifyJoin(string $email, #[\SensitiveParameter] string $code, string $deviceName): array
    {
        $body = $this->json(fn () => $this->request()->post('/api/v1/accounts/verification', [
            'email' => $email,
            'code' => $code,
            'device_name' => $deviceName,
        ]), 'guest-verify');

        return $this->issued($body);
    }

    /** `POST /accounts/verification/resend`: 202 and the same sentence for any address. */
    public function resendJoinCode(string $email): string
    {
        $body = $this->json(fn () => $this->request()->post('/api/v1/accounts/verification/resend', ['email' => $email]), 'guest-verify-resend');

        return $this->stringOrNull($body, 'message') ?? 'If that address is waiting for a code, a new one is on its way.';
    }

    /** `POST /password-reset-links`: 202 and the same sentence for any address. */
    public function sendResetLink(string $email): string
    {
        $body = $this->json(fn () => $this->request()->post('/api/v1/password-reset-links', ['email' => $email]), 'forgot');

        return $this->stringOrNull($body, 'message') ?? 'If that address has an account, a reset link is on its way.';
    }

    /** `POST /password-resets`: every phone and browser is signed out, this one included. */
    public function resetPassword(#[\SensitiveParameter] string $token, string $email, #[\SensitiveParameter] string $password): string
    {
        $body = $this->json(fn () => $this->request()->post('/api/v1/password-resets', [
            'token' => $token,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $password,
        ]), 'password-resets');

        return $this->stringOrNull($body, 'message') ?? 'Your password has been reset. Sign in with the new one.';
    }

    /**
     * `GET /me/setup` (a setup token is enough): where the account is in its welcome steps, and
     * the genres the interests step offers.
     *
     * @return array{setup: array{verified_email: bool, onboarded: bool, step: string}, email: string|null, pending_email: string|null, genres: list<string>}
     */
    public function setup(): array
    {
        $body = $this->json(fn () => $this->authorized()->get('/api/v1/me/setup'));

        return [
            'setup' => $this->setupState($body['setup'] ?? null),
            'email' => $this->stringOrNull($body, 'email'),
            'pending_email' => $this->stringOrNull($body, 'pending_email'),
            'genres' => array_values(array_filter(is_array($body['genres'] ?? null) ? $body['genres'] : [], 'is_string')),
        ];
    }

    /**
     * `POST /me/verification`: the code sent to a new address, or to an old account's own. When
     * it finishes setup, the answer carries a full token once, to swap in.
     *
     * @return array{setup: array{verified_email: bool, onboarded: bool, step: string}, email: string|null, token: string|null}
     */
    public function verifyEmail(#[\SensitiveParameter] string $code): array
    {
        $body = $this->json(fn () => $this->authorized()->post('/api/v1/me/verification', ['code' => $code]), 'verify');

        return [
            'setup' => $this->setupState($body['setup'] ?? null),
            'email' => $this->stringOrNull($body, 'email'),
            'token' => $this->stringOrNull($body, 'token'),
        ];
    }

    /** `POST /me/verification/resend`. */
    public function resendEmailCode(): string
    {
        $body = $this->json(fn () => $this->authorized()->post('/api/v1/me/verification/resend'), 'verify-resend');

        return $this->stringOrNull($body, 'message') ?? 'A new code is on its way.';
    }

    /**
     * `POST /me/onboarding/profile` (setup token), or `POST /me/profile` (full token) when
     * $settings is true. The same form either way; photos aren't sent from the app yet, but the
     * fan can remove the ones they have.
     *
     * @param  array{name: string, handle: string, bio?: string, pronouns?: string, links?: string, remove_avatar?: bool, remove_cover?: bool}  $form
     * @return array<string, mixed> The saved profile.
     */
    public function saveProfile(array $form, bool $settings = false): array
    {
        $parts = [];
        foreach (['name', 'handle', 'bio', 'pronouns', 'links'] as $field) {
            if (array_key_exists($field, $form)) {
                $parts[] = ['name' => $field, 'contents' => (string) $form[$field]];
            }
        }
        foreach (['remove_avatar', 'remove_cover'] as $flag) {
            $parts[] = ['name' => $flag, 'contents' => ! empty($form[$flag]) ? '1' : '0'];
        }

        $path = $settings ? '/api/v1/me/profile' : '/api/v1/me/onboarding/profile';
        $body = $this->json(fn () => $this->authorized()->asMultipart()->post($path, $parts), 'profile-changes');

        return $this->person($this->expectArray($body, 'profile'));
    }

    /**
     * `PUT /me/onboarding/interests`: the last welcome step. The setup token is traded for a full
     * one, returned once.
     *
     * @param  list<string>  $genres
     * @return array{user: array<string, mixed>, token: string}
     */
    public function saveInterests(array $genres): array
    {
        $body = $this->json(fn () => $this->authorized()->put('/api/v1/me/onboarding/interests', ['genres' => array_values($genres)]), 'profile-changes');

        if (! is_string($body['token'] ?? null) || $body['token'] === '') {
            throw new ApiFailed('bad_payload', 200);
        }

        return ['user' => $this->person($this->expectArray($body, 'user')), 'token' => $body['token']];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{token: string, user: array<string, mixed>, step: string}
     */
    private function issued(array $body): array
    {
        if (! is_string($body['token'] ?? null) || ! is_array($body['user'] ?? null)) {
            throw new ApiFailed('bad_payload', 200);
        }

        return [
            'token' => $body['token'],
            'user' => $this->person($body['user']),
            'step' => $this->setupState($body['setup'] ?? null)['step'],
        ];
    }

    /** @return array{verified_email: bool, onboarded: bool, step: string} */
    private function setupState(mixed $setup): array
    {
        // An API from before setup tokens sent no "setup": everything it issued was full.
        if (! is_array($setup)) {
            return ['verified_email' => true, 'onboarded' => true, 'step' => 'done'];
        }

        return [
            'verified_email' => (bool) ($setup['verified_email'] ?? true),
            'onboarded' => (bool) ($setup['onboarded'] ?? true),
            'step' => is_string($setup['step'] ?? null) ? $setup['step'] : 'unknown',
        ];
    }
}
