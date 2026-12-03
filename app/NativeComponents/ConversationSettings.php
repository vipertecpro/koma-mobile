<?php

namespace App\NativeComponents;

use App\Native\Screen;
use App\Services\KomaApi;
use Illuminate\View\View;
use Native\Mobile\Attributes\On;
use Native\Mobile\Events\Alert\ButtonPressed;
use Native\Mobile\Facades\Dialog;

/**
 * A conversation's settings: its name and timer (admins), its members (admins add, remove and
 * promote; anyone can leave a group), and the fan's read receipts. The server enforces who may
 * do what; this screen only hides what the fan can't do.
 */
class ConversationSettings extends Screen
{
    public const TIMERS = ['off' => 'Off', 'day' => '24 hours', 'week' => '7 days'];

    public int $id = 0;

    /** @var array<string, mixed>|null */
    public ?array $conversation = null;

    public string $name = '';

    public string $add = '';

    /** The member a "Remove" alert is asking about, as a position in the members list. */
    public ?int $removing = null;

    public function mount(): void
    {
        $this->id = (int) $this->param('chat');
        $view = $this->load(fn () => $this->koma()->conversation($this->id));

        if ($view !== null) {
            $this->take($view);
        }
    }

    public function navTitle(): string
    {
        return 'Conversation';
    }

    public function isAdmin(): bool
    {
        return ($this->conversation['role'] ?? null) === 'admin' && ($this->conversation['status'] ?? null) === 'active';
    }

    public function timer(): string
    {
        return match ((int) ($this->conversation['disappear_after'] ?? 0)) {
            0 => 'off',
            86_400 => 'day',
            default => 'week',
        };
    }

    public function rename(): void
    {
        $name = trim($this->name);

        if ($name === '' || mb_strlen($name) > KomaApi::GROUP_NAME_MAX) {
            $this->fieldErrors = ['name' => ['Up to '.KomaApi::GROUP_NAME_MAX.' characters.']];

            return;
        }

        $this->update(['name' => $name]);
    }

    public function setTimer(int $index): void
    {
        $keys = array_keys(self::TIMERS);

        if (isset($keys[$index])) {
            $this->update(['disappearing' => $keys[$index]]);
        }
    }

    public function addMembers(): void
    {
        $handles = array_values(array_unique(array_filter(
            array_map(fn (string $h) => ltrim(trim($h), '@'), preg_split('/[\s,]+/', $this->add) ?: []),
            fn (string $h) => preg_match('/^[A-Za-z0-9_.]{3,30}$/', $h) === 1,
        )));

        if ($handles === []) {
            $this->fieldErrors = ['handles' => ['Type one or more @handles.']];

            return;
        }

        $view = $this->act(fn () => $this->koma()->addMembers($this->id, array_slice($handles, 0, 31)));

        if ($view !== null) {
            $this->add = '';
            $this->take($view);
            $this->say('Added. People who don’t follow you are invited instead.');
        }
    }

    public function toggleAdmin(int $index): void
    {
        $member = $this->conversation['members'][$index] ?? null;

        if (! is_array($member) || ! empty($member['is_me'])) {
            return;
        }

        $role = ($member['role'] ?? null) === 'admin' ? 'member' : 'admin';

        if ($this->act(function () use ($member, $role) {
            $this->koma()->setRole($this->id, $member['person']['handle'], $role);

            return true;
        })) {
            $this->conversation['members'][$index]['role'] = $role;
        }
    }

    /** "Remove" on someone, or "Leave" for the fan: confirm first. */
    public function askRemove(int $index): void
    {
        $member = $this->conversation['members'][$index] ?? null;

        if (! is_array($member)) {
            return;
        }

        $this->removing = $index;
        $me = ! empty($member['is_me']);
        Dialog::alert(
            $me ? 'Leave this group?' : 'Remove '.($member['person']['name'] ?? 'them').'?',
            $me ? 'You won’t see new messages unless someone adds you again.' : 'They won’t see new messages in this group.',
            [['label' => 'Cancel', 'style' => 'cancel'], ['label' => $me ? 'Leave' : 'Remove', 'style' => 'destructive']],
        )->id('remove-member');
    }

    #[On(ButtonPressed::class)]
    public function answered(string $label, ?string $id = null): void
    {
        if ($id !== 'remove-member' || $this->removing === null) {
            return;
        }

        $member = $this->conversation['members'][$this->removing] ?? null;
        $this->removing = null;

        if (! is_array($member) || ! in_array($label, ['Leave', 'Remove'], true)) {
            return;
        }

        if (! $this->act(function () use ($member) {
            $this->koma()->removeMember($this->id, $member['person']['handle']);

            return true;
        })) {
            return;
        }

        if (! empty($member['is_me'])) {
            $this->replace('/messages');

            return;
        }

        $this->mount();
    }

    public function render(): View
    {
        return view('native.conversation-settings', ['nameMax' => KomaApi::GROUP_NAME_MAX, 'timers' => self::TIMERS, 'isAdmin' => $this->isAdmin(), 'timer' => $this->timer()]);
    }

    protected function missingMessage(): string
    {
        return "This conversation isn't there, or you're no longer in it.";
    }

    /** @param array{name?: string, disappearing?: string} $settings */
    private function update(array $settings): void
    {
        $view = $this->act(fn () => $this->koma()->updateConversation($this->id, $settings));

        if ($view !== null) {
            $this->take($view);
            $this->haptic();
        }
    }

    /** @param array<string, mixed> $view */
    private function take(array $view): void
    {
        unset($view['messages']);
        $this->conversation = $view;
        $this->name = (string) ($view['name'] ?? $view['title']);
    }
}
