<?php

namespace App\Services\Api;

use App\Exceptions\Api\ApiFailed;

/**
 * Messages (docs/23-messages.md in the server). Every route that names a conversation answers
 * 404 to anyone who isn't in it. With no socket on the phone, the app asks the cheap pulse while
 * the inbox or a conversation is open, and loads more only when its version moves.
 */
trait MessageCalls
{
    /** The longest text a message may hold, in Unicode code points, as the server counts. */
    public const MESSAGE_MAX = 2000;

    /** The longest group name, as the server's `MAX_NAME` counts it. */
    public const GROUP_NAME_MAX = 60;

    /**
     * @return array{version: string, unread: array{inbox: int, requests: int}}
     */
    public function pulse(): array
    {
        $body = $this->json(fn () => $this->authorized()->get('/api/v1/conversations/pulse'));

        return ['version' => (string) ($body['version'] ?? ''), 'unread' => $this->unread($body['unread'] ?? null)];
    }

    /**
     * A page of the inbox or of requests, newest activity first.
     *
     * @return array{conversations: list<array<string, mixed>>, next: int|null, unread: array{inbox: int, requests: int}, read_receipts: bool}
     */
    public function conversations(string $folder = 'inbox', ?int $before = null): array
    {
        $body = $this->json(fn () => $this->authorized()->get('/api/v1/conversations', array_filter([
            'folder' => $folder === 'requests' ? 'requests' : 'inbox',
            'before' => $before,
        ])));

        return [
            'conversations' => array_values(array_filter(
                $this->records($body, 'conversations'),
                fn (array $card) => is_int($card['id'] ?? null),
            )),
            'next' => is_int($body['next'] ?? null) ? $body['next'] : null,
            'unread' => $this->unread($body['unread'] ?? null),
            'read_receipts' => (bool) ($body['read_receipts'] ?? true),
        ];
    }

    /**
     * One conversation: its members and a page of messages, older ones before $before, or only
     * the ones after $after (the catch-up after a pulse moved).
     *
     * @return array<string, mixed>
     */
    public function conversation(int $id, ?int $before = null, ?int $after = null): array
    {
        $query = $after !== null ? ['after' => $after] : array_filter(['before' => $before]);

        return $this->conversationView($this->json(fn () => $this->authorized()->get("/api/v1/conversations/{$id}", $query)));
    }

    /**
     * Starts a direct conversation (or a request, if they don't follow the fan back).
     *
     * @return array<string, mixed>
     */
    public function startConversation(string $handle, string $body, string $clientId): array
    {
        return $this->conversationView($this->json(fn () => $this->authorized()->post('/api/v1/conversations', [
            'to' => $handle,
            'body' => $body,
            'client_id' => $clientId,
        ]), 'conversations'));
    }

    /**
     * @param  list<string>  $handles
     * @return array<string, mixed>
     */
    public function startGroup(string $name, array $handles): array
    {
        return $this->conversationView($this->json(fn () => $this->authorized()->post('/api/v1/conversations', [
            'name' => $name,
            'handles' => array_values($handles),
        ]), 'conversations'));
    }

    /**
     * Sends a message. A repeat with the same client_id returns the first one's id, so a retry
     * after a lost answer never sends twice.
     */
    public function sendMessage(int $conversation, string $body, string $clientId): int
    {
        $answer = $this->json(fn () => $this->authorized()->post("/api/v1/conversations/{$conversation}/messages", [
            'body' => $body,
            'client_id' => $clientId,
        ]), 'messages');

        if (! is_int($answer['id'] ?? null)) {
            throw new ApiFailed('bad_payload', 200);
        }

        return $answer['id'];
    }

    /** Marks the conversation read up to $message; returns what's still unread in it. */
    public function markRead(int $conversation, int $message): int
    {
        return (int) ($this->json(fn () => $this->authorized()->post("/api/v1/conversations/{$conversation}/read", ['message_id' => $message]), 'message-reads')['unread'] ?? 0);
    }

    /** @return array<string, mixed> */
    public function acceptConversation(int $id): array
    {
        return $this->conversationView($this->json(fn () => $this->authorized()->post("/api/v1/conversations/{$id}/acceptance"), 'conversation-changes'));
    }

    public function declineConversation(int $id): void
    {
        $this->send(fn () => $this->authorized()->delete("/api/v1/conversations/{$id}/acceptance"), 'conversation-changes');
    }

    /**
     * Renames a group (`name`) or sets the timer (`disappearing`: off, day or week).
     *
     * @param  array{name?: string, disappearing?: string}  $settings
     * @return array<string, mixed>
     */
    public function updateConversation(int $id, array $settings): array
    {
        return $this->conversationView($this->json(fn () => $this->authorized()->put("/api/v1/conversations/{$id}", $settings), 'conversation-changes'));
    }

    /**
     * @param  list<string>  $handles
     * @return array<string, mixed>
     */
    public function addMembers(int $id, array $handles): array
    {
        return $this->conversationView($this->json(fn () => $this->authorized()->post("/api/v1/conversations/{$id}/members", ['handles' => array_values($handles)]), 'conversation-changes'));
    }

    public function setRole(int $id, string $handle, string $role): void
    {
        $this->send(fn () => $this->authorized()->put($this->memberPath($id, $handle), ['role' => $role === 'admin' ? 'admin' : 'member']), 'conversation-changes');
    }

    /** Removes someone from a group, or leaves it when $handle is the fan's own. */
    public function removeMember(int $id, string $handle): void
    {
        $this->send(fn () => $this->authorized()->delete($this->memberPath($id, $handle)), 'conversation-changes');
    }

    /**
     * People the fan follows who can be messaged, and the composer's limits.
     *
     * @return array{contacts: list<array<string, mixed>>, limits: array<string, int>}
     */
    public function contacts(): array
    {
        $body = $this->json(fn () => $this->authorized()->get('/api/v1/contacts'));
        $limits = is_array($body['limits'] ?? null) ? array_filter($body['limits'], 'is_int') : [];

        return [
            'contacts' => array_values(array_map(
                fn (array $person) => $this->person($person),
                array_filter($this->records($body, 'contacts'), fn (array $p) => is_string($p['handle'] ?? null)),
            )),
            'limits' => ['body' => self::MESSAGE_MAX, 'name' => self::GROUP_NAME_MAX, 'members' => 32, ...$limits],
        ];
    }

    public function setReadReceipts(bool $on): bool
    {
        return (bool) ($this->json(fn () => $this->authorized()->put('/api/v1/me/read-receipts', ['on' => $on]), 'conversation-changes')['read_receipts'] ?? $on);
    }

    /**
     * @param  array<string, mixed>  $view
     * @return array<string, mixed>
     */
    private function conversationView(array $view): array
    {
        if (! is_int($view['id'] ?? null)) {
            throw new ApiFailed('bad_payload', 200);
        }

        $view['members'] = array_values(array_filter(
            is_array($view['members'] ?? null) ? $view['members'] : [],
            fn ($member) => is_array($member) && is_array($member['person'] ?? null) && is_string($member['person']['handle'] ?? null),
        ));
        foreach ($view['members'] as $index => $member) {
            $view['members'][$index]['person'] = $this->person($member['person']);
        }
        $view['messages'] = array_values(array_filter(
            is_array($view['messages'] ?? null) ? $view['messages'] : [],
            fn ($message) => is_array($message) && is_int($message['id'] ?? null),
        ));
        $view['people'] = is_array($view['people'] ?? null) ? array_values(array_filter($view['people'], 'is_array')) : [];
        $view['next'] = is_int($view['next'] ?? null) ? $view['next'] : null;
        $view['more'] = (bool) ($view['more'] ?? false);
        $view['title'] = is_string($view['title'] ?? null) ? $view['title'] : '';
        $view['kind'] = ($view['kind'] ?? null) === 'group' ? 'group' : 'direct';
        $view['role'] = ($view['role'] ?? null) === 'admin' ? 'admin' : 'member';
        $view['status'] = is_string($view['status'] ?? null) ? $view['status'] : 'active';
        $view['send_block'] = is_string($view['send_block'] ?? null) ? $view['send_block'] : null;
        $view['read_message_id'] = (int) ($view['read_message_id'] ?? 0);

        return $view;
    }

    /** @return array{inbox: int, requests: int} */
    private function unread(mixed $unread): array
    {
        $unread = is_array($unread) ? $unread : [];

        return ['inbox' => max(0, (int) ($unread['inbox'] ?? 0)), 'requests' => max(0, (int) ($unread['requests'] ?? 0))];
    }

    private function memberPath(int $id, string $handle): string
    {
        return "/api/v1/conversations/{$id}/members/".basename($this->userPath($handle));
    }
}
