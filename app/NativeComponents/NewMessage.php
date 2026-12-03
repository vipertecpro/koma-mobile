<?php

namespace App\NativeComponents;

use App\Native\Screen;
use App\Services\KomaApi;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * A new message to one fan: pick someone the fan follows, or type a handle. Someone who doesn't
 * follow the fan back gets it as a request. Whoever can't be messaged, for whatever reason, the
 * API gives the same answer. The client_id is made once per draft, so sending again after a
 * lost answer finds the conversation already started.
 */
class NewMessage extends Screen
{
    public string $to = '';

    public string $body = '';

    public string $clientId = '';

    /** @var list<array<string, mixed>> */
    public array $contacts = [];

    public function mount(): void
    {
        $kept = $this->draft('message.new');
        $to = $this->data('to') ?? ($kept['to'] ?? null);
        $this->to = is_string($to) && preg_match('/^'.KomaApi::HANDLE.'$/', $to) === 1 ? $to : $this->to;
        $this->body = $this->body !== '' ? $this->body : (string) ($kept['body'] ?? '');
        $this->clientId = $this->clientId !== '' ? $this->clientId : (string) ($kept['client_id'] ?? Str::uuid());

        $contacts = $this->optional(fn () => $this->koma()->contacts());
        $this->contacts = $contacts['contacts'] ?? $this->contacts;
    }

    public function hidesTabBar(): bool
    {
        return true;
    }

    public function navTitle(): string
    {
        return 'New message';
    }

    public function pick(int $index): void
    {
        $handle = $this->contacts[$index]['handle'] ?? null;

        if (is_string($handle)) {
            $this->to = $handle;
        }
    }

    public function updatedBody(): void
    {
        $this->keep();
    }

    public function send(): void
    {
        $to = ltrim(trim($this->to), '@');
        $body = trim($this->body);
        $this->fieldErrors = [];

        if (preg_match('/^'.KomaApi::HANDLE.'$/', $to) !== 1) {
            $this->fieldErrors['to'] = ['Choose someone, or type their @handle.'];
        }
        if ($body === '') {
            $this->fieldErrors['body'] = ['Write something first.'];
        } elseif (mb_strlen($body) > KomaApi::MESSAGE_MAX) {
            $this->fieldErrors['body'] = ['Messages hold up to 2,000 characters.'];
        }
        if ($this->fieldErrors !== []) {
            return;
        }

        $this->keep();
        $view = $this->act(fn () => $this->koma()->startConversation($to, $body, $this->clientId));

        if ($view === null) {
            return;
        }

        $this->dropDraft('message.new');
        $this->body = '';
        $this->haptic();
        $this->replace("/messages/{$view['id']}");
    }

    public function render(): View
    {
        return view('native.new-message', ['max' => KomaApi::MESSAGE_MAX]);
    }

    private function keep(): void
    {
        $this->keepDraft('message.new', ['to' => $this->to, 'body' => mb_substr($this->body, 0, KomaApi::MESSAGE_MAX + 100), 'client_id' => $this->clientId]);
    }
}
