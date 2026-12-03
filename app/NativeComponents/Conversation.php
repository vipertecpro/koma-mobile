<?php

namespace App\NativeComponents;

use App\Exceptions\Api\ApiFailed;
use App\Exceptions\Api\InvalidInput;
use App\Exceptions\Api\NotFound;
use App\Exceptions\Api\TooManyAttempts;
use App\Exceptions\Api\Unauthenticated;
use App\Native\Concerns\FollowsPulse;
use App\Native\Screen;
use App\Services\KomaApi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Native\Mobile\Attributes\Poll;

/**
 * One conversation: its messages, oldest at the top, and a box to write in at the foot.
 *
 * - While it's open the pulse is asked every 6 seconds; when it moves, only the messages after
 *   the last one shown are fetched (`?after=`), and the conversation is marked read.
 * - Every send carries a client_id kept with the message on the phone. A send whose answer is
 *   lost or refused stays in the thread as "Not sent" with a retry, and the retry sends the same
 *   client_id, so the server stores it once whatever happened. The outbox is kept as a draft for
 *   this account, so neither a lost connection nor signing in again loses a message.
 * - A request (someone the fan doesn't follow wrote first) shows Accept and Decline instead.
 * - A disappearing message leaves the screen when its time is up, on the next tick, as the server
 *   stops sending it then. The catch-up only asks for newer messages, so it can't do that alone.
 */
class Conversation extends Screen
{
    use FollowsPulse;

    public int $id = 0;

    /** @var array<string, mixed>|null The conversation, as the API sends it, without its messages. */
    public ?array $conversation = null;

    /** @var list<array<string, mixed>> Messages, oldest first. */
    public array $messages = [];

    /** A cursor for older messages, or null at the start of the conversation. */
    public ?int $older = null;

    /** @var list<array{client_id: string, body: string, failed: bool, reason: string|null}> Sent from here, not yet stored by the server. */
    public array $outbox = [];

    public string $body = '';

    public function mount(): void
    {
        $this->id = (int) $this->param('chat');
        $kept = $this->draft("message.{$this->id}");
        $this->body = $this->body !== '' ? $this->body : (string) ($kept['body'] ?? '');
        $outbox = $this->draft("outbox.{$this->id}");
        $this->outbox = is_array($outbox['messages'] ?? null) ? array_values($outbox['messages']) : $this->outbox;
        // One still marked as sending was cut off (the app closed mid-send): offer Retry, which
        // reuses its client_id, so it can't arrive twice.
        foreach ($this->outbox as $i => $pending) {
            $this->outbox[$i]['failed'] = true;
            $this->outbox[$i]['n'] ??= random_int(1, PHP_INT_MAX);
        }

        $view = $this->load(fn () => $this->koma()->conversation($this->id));

        if ($view === null) {
            return;
        }

        $this->take($view, replace: true);
        $this->lastTick = now()->getTimestamp();
        $this->markRead();
    }

    public function onResume(): void
    {
        $this->catchUp();
    }

    public function refresh(): void
    {
        $this->mount();
    }

    #[Poll(6000)]
    public function tick(): void
    {
        $this->messages = $this->unexpired($this->messages);

        // After a 404 (removed from the group) or any other failure, the timer stops asking.
        if ($this->failure === null && $this->conversation !== null && $this->pulseMoved() && $this->catchUp()) {
            $this->caughtUp();
        }
    }

    public function hidesTabBar(): bool
    {
        return true;
    }

    public function navTitle(): string
    {
        return (string) ($this->conversation['title'] ?? 'Message');
    }

    public function earlier(): void
    {
        if ($this->older === null) {
            return;
        }

        $view = $this->optional(fn () => $this->koma()->conversation($this->id, before: $this->older));

        if ($view === null) {
            $this->say("Earlier messages didn't load. Try again in a moment.");

            return;
        }

        $this->messages = $this->merge($view['messages'], $this->messages);
        $this->older = $view['next'];
    }

    public function send(): void
    {
        $body = trim($this->body);

        if ($body === '') {
            return;
        }

        if (mb_strlen($body) > KomaApi::MESSAGE_MAX) {
            $this->fieldErrors = ['body' => ['Messages hold up to 2,000 characters. This one has '.number_format(mb_strlen($body)).'.']];

            return;
        }

        $this->outbox[] = ['client_id' => (string) Str::uuid(), 'n' => random_int(1, PHP_INT_MAX), 'body' => $body, 'failed' => false, 'reason' => null];
        $this->body = '';
        $this->dropDraft("message.{$this->id}");
        $this->deliver(array_key_last($this->outbox));
    }

    /** "Retry" on a message that didn't send: the same client_id, so it can't arrive twice. */
    public function resend(int $n): void
    {
        $index = $this->pending($n);

        if ($index !== null && $this->outbox[$index]['failed']) {
            $this->deliver($index);
        }
    }

    /** Drops a message that didn't send, after the fan chose to. */
    public function discard(int $n): void
    {
        // Found by its own number, not its place: a double tap can't delete the one below it.
        $index = $this->pending($n);

        if ($index !== null && $this->outbox[$index]['failed']) {
            array_splice($this->outbox, $index, 1);
            $this->keepOutbox();
        }
    }

    /** Each time the box loses focus, what's in it is kept for this account. */
    public function updatedBody(): void
    {
        if (trim($this->body) !== '') {
            $this->keepDraft("message.{$this->id}", ['body' => mb_substr($this->body, 0, KomaApi::MESSAGE_MAX + 100)]);
        }
    }

    public function accept(): void
    {
        $view = $this->act(fn () => $this->koma()->acceptConversation($this->id));

        if ($view !== null) {
            $this->haptic();
            $this->take($view, replace: true);
        }
    }

    public function decline(): void
    {
        if ($this->act(function () {
            $this->koma()->declineConversation($this->id);

            return true;
        })) {
            $this->replace('/messages');
        }
    }

    public function openSettings(): void
    {
        $this->navigate("/messages/{$this->id}/settings");
    }

    /** Whether the fan was written to by someone they don't follow and hasn't answered yet. */
    public function isRequest(): bool
    {
        return ($this->conversation['status'] ?? null) === 'request';
    }

    public function render(): View
    {
        $names = [];
        foreach ($this->conversation['members'] ?? [] as $member) {
            $names[$member['person']['id'] ?? 0] = (string) ($member['person']['name'] ?? '');
        }
        foreach ($this->conversation['people'] ?? [] as $person) {
            $names[$person['id'] ?? 0] ??= (string) ($person['name'] ?? '');
        }

        return view('native.conversation', ['names' => $names, 'max' => KomaApi::MESSAGE_MAX, 'isRequest' => $this->isRequest()]);
    }

    protected function missingMessage(): string
    {
        return "This conversation isn't there, or you're no longer in it.";
    }

    private function pending(int $n): ?int
    {
        foreach ($this->outbox as $index => $pending) {
            if (($pending['n'] ?? null) === $n) {
                return $index;
            }
        }

        return null;
    }

    private function deliver(int $index): void
    {
        $message = $this->outbox[$index];
        $this->outbox[$index]['failed'] = false;
        $this->keepOutbox();

        try {
            if ($this->lockedOut()) {
                $this->outbox[$index]['failed'] = true;
                $this->keepOutbox();

                return;
            }
            $this->koma()->sendMessage($this->id, $message['body'], $message['client_id']);
        } catch (Unauthenticated $e) {
            // Kept in the outbox: the same fan gets it back after signing in again.
            $this->outbox[$index]['failed'] = true;
            $this->keepOutbox();
            $this->signedOut($e);

            return;
        } catch (NotFound) {
            $this->outbox[$index] = [...$message, 'failed' => true, 'reason' => "You're no longer in this conversation."];
            $this->keepOutbox();

            return;
        } catch (InvalidInput|TooManyAttempts|ApiFailed $e) {
            $this->outbox[$index] = [...$message, 'failed' => true, 'reason' => $e->getMessage()];
            $this->keepOutbox();

            return;
        }

        array_splice($this->outbox, $index, 1);
        $this->keepOutbox();
        $this->haptic();
        $this->catchUp();
    }

    /** Fetches only what came after the last message shown, then marks it read. */
    private function catchUp(): bool
    {
        $last = $this->messages === [] ? null : end($this->messages)['id'];
        $view = $last === null
            ? $this->quietly(fn () => $this->koma()->conversation($this->id))
            : $this->quietly(fn () => $this->koma()->conversation($this->id, after: $last));

        if ($view === null) {
            return false;
        }

        // Over a hundred new ones: start again from the newest page instead of a gap.
        $this->take($view, replace: $last === null || $view['more']);
        $this->markRead();

        return true;
    }

    /** @param array<string, mixed> $view */
    private function take(array $view, bool $replace): void
    {
        $messages = $view['messages'];
        unset($view['messages']);
        $this->conversation = $view;
        $this->messages = $replace ? $this->merge([], $messages) : $this->merge($this->messages, $messages);

        if ($replace) {
            $this->older = $view['next'];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $a
     * @param  list<array<string, mixed>>  $b
     * @return list<array<string, mixed>>
     */
    private function merge(array $a, array $b): array
    {
        $byId = [];
        foreach ([...$a, ...$b] as $message) {
            $byId[$message['id']] = $message;
        }
        ksort($byId);

        return $this->unexpired(array_values($byId));
    }

    /**
     * @param  list<array<string, mixed>>  $messages
     * @return list<array<string, mixed>>
     */
    private function unexpired(array $messages): array
    {
        $now = now();

        return array_values(array_filter(
            $messages,
            fn (array $message) => ! is_string($message['expires_at'] ?? null) || Carbon::parse($message['expires_at'])->isAfter($now),
        ));
    }

    private function markRead(): void
    {
        $last = $this->messages === [] ? 0 : (int) end($this->messages)['id'];

        if ($this->isRequest() || $last <= (int) ($this->conversation['read_message_id'] ?? 0)) {
            return;
        }

        if ($this->quietly(fn () => $this->koma()->markRead($this->id, $last)) !== null) {
            $this->conversation['read_message_id'] = $last;
        }
    }

    private function keepOutbox(): void
    {
        $this->outbox === []
            ? $this->dropDraft("outbox.{$this->id}")
            : $this->keepDraft("outbox.{$this->id}", ['messages' => $this->outbox]);
    }
}
