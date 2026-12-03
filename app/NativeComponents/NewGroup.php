<?php

namespace App\NativeComponents;

use App\Native\Screen;
use App\Services\KomaApi;
use Illuminate\View\View;

/**
 * A new group: a name and up to 31 others from the people the fan follows. Those who follow
 * the fan join at once; anyone else is invited and must accept.
 */
class NewGroup extends Screen
{
    public string $name = '';

    /** @var list<array<string, mixed>> */
    public array $contacts = [];

    /** @var list<int> Positions in. */
    public array $picked = [];

    public int $maxMembers = 32;

    public bool $creating = false;

    public function mount(): void
    {
        $contacts = $this->load(fn () => $this->koma()->contacts());

        if ($contacts !== null) {
            $this->contacts = $contacts['contacts'];
            $this->maxMembers = max(2, (int) ($contacts['limits']['members'] ?? 32));
        }
    }

    public function navTitle(): string
    {
        return 'New group';
    }

    public function toggle(int $index): void
    {
        if (! isset($this->contacts[$index])) {
            return;
        }

        if (in_array($index, $this->picked, true)) {
            $this->picked = array_values(array_diff($this->picked, [$index]));
        } elseif (count($this->picked) < $this->maxMembers - 1) {
            $this->picked[] = $index;
        } else {
            $this->say('A group holds up to '.$this->maxMembers.' people, you included.');
        }
    }

    public function create(): void
    {
        $name = trim($this->name);
        $handles = array_values(array_filter(array_map(fn (int $i) => $this->contacts[$i]['handle'] ?? null, $this->picked), 'is_string'));

        if ($name === '' || mb_strlen($name) > KomaApi::GROUP_NAME_MAX) {
            $this->fieldErrors = ['name' => ['Give the group a name of up to '.KomaApi::GROUP_NAME_MAX.' characters.']];

            return;
        }
        if ($handles === []) {
            $this->say('Choose at least one person.');

            return;
        }
        if ($this->creating) {
            return;
        }

        $this->creating = true;
        $view = $this->act(fn () => $this->koma()->startGroup($name, $handles));
        $this->creating = false;

        if ($view !== null) {
            $this->haptic();
            $this->replace("/messages/{$view['id']}");
        }
    }

    public function render(): View
    {
        return view('native.new-group', ['nameMax' => KomaApi::GROUP_NAME_MAX]);
    }
}
