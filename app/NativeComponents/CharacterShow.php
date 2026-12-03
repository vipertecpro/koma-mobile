<?php

namespace App\NativeComponents;

use App\Native\Screen;
use App\Native\SeriesTheme;
use App\Native\WearsSeriesColour;
use App\Services\Reminders;
use Illuminate\View\View;

/**
 * A character, in the colour of the series they're best known for: who they are, where they
 * appear and with whom, and the bonds fans keep with them: their 推し, and a birthday wish on
 * the day (in Japan). Choosing a 推し also sets the phone's yearly birthday reminder.
 */
class CharacterShow extends Screen implements WearsSeriesColour
{
    public string $slug = '';

    /** @var array<string, mixed> */
    public array $character = [];

    /** @var list<array<string, mixed>> */
    public array $appearances = [];

    /** @var list<array<string, mixed>> */
    public array $costars = [];

    /** @var array<string, mixed> */
    public array $bonds = [];

    public bool $busy = false;

    public bool $bioOpen = false;

    public function mount(): void
    {
        $this->slug = (string) $this->param('slug');
        $detail = $this->load(fn () => $this->koma()->character($this->slug));

        if ($detail === null) {
            return;
        }

        $this->character = $detail['character'];
        $this->appearances = $detail['appearances'];
        $this->costars = $detail['costars'];
        $this->bonds = $detail['bonds'];
        $this->wearColour();
    }

    public function onResume(): void
    {
        $this->wearColour();
    }

    public function refresh(): void
    {
        $this->mount();
    }

    public function navTitle(): string
    {
        return (string) ($this->character['name'] ?? 'Character');
    }

    /** Makes them the fan's 推し (letting the last one go) and sets the birthday reminder. */
    public function chooseOshi(): void
    {
        $this->bond(function () {
            $result = $this->koma()->chooseOshi($this->slug);
            $birthday = is_array($result['bonds']['birthday'] ?? null) ? $result['bonds']['birthday'] : null;
            app(Reminders::class)->oshi($result['character'], $birthday);
            $this->say(($result['character']['name'] ?? 'They').' is your 推し now.');

            return $result['bonds'];
        });
    }

    public function releaseOshi(): void
    {
        $this->bond(function () {
            $result = $this->koma()->releaseOshi($this->slug);
            app(Reminders::class)->oshi(null, null);

            return $result['bonds'];
        });
    }

    /** お誕生日おめでとう: only on the day; the API turns any other day away. */
    public function wish(): void
    {
        $this->bond(fn () => $this->koma()->wish($this->slug)['bonds']);
    }

    public function toggleBio(): void
    {
        $this->bioOpen = ! $this->bioOpen;
    }

    public function render(): View
    {
        return view('native.character-show');
    }

    protected function missingMessage(): string
    {
        return "This character isn't on Koma, or they have been taken down.";
    }

    private function wearColour(): void
    {
        SeriesTheme::wear($this->appearances[0]['theme_colour'] ?? null);
    }

    /** @param  \Closure(): array<string, mixed>  $call */
    private function bond(\Closure $call): void
    {
        if ($this->busy) {
            return;
        }

        $this->busy = true;
        $bonds = $this->act($call);
        $this->busy = false;

        if (is_array($bonds)) {
            $this->bonds = $bonds;
            $this->haptic();
        }
    }
}
