<?php

namespace App\NativeComponents;

use App\Exceptions\Api\ApiFailed;
use App\Native\Screen;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * The welcome steps, opened with a setup token: prove the email (only for an older account that
 * never did), then name and handle, then favourite genres. The last step trades the setup token
 * for a full one, which is swapped in before Home opens. The setup token lasts 24 hours; if it
 * runs out the fan signs in again and lands back here.
 */
class Welcome extends Screen
{
    /** 'verify', 'profile' or 'interests'. */
    public string $step = 'profile';

    public ?string $email = null;

    public ?string $pendingEmail = null;

    public string $code = '';

    public string $name = '';

    public string $handle = '';

    public string $bio = '';

    public string $pronouns = '';

    /** @var list<string> */
    public array $genres = [];

    /** @var list<int> Positions in the fan picked. */
    public array $picked = [];

    public function mount(): void
    {
        $setup = $this->load(fn () => $this->koma()->setup());

        if ($setup === null) {
            return;
        }

        $this->email = $setup['email'];
        $this->pendingEmail = $setup['pending_email'];
        $this->genres = $setup['genres'];

        if ($setup['setup']['step'] === 'done') {
            // Finished elsewhere (on the website). A setup token can't become a full one without
            // a step to finish, so sign in again for a full token.
            $this->finishedElsewhere();

            return;
        }

        $this->step = ! $setup['setup']['verified_email'] ? 'verify' : ($setup['setup']['onboarded'] ? 'interests' : 'profile');

        $name = $this->data('name');
        $handle = $this->data('handle') ?? session('koma.handle');
        $this->name = $this->name !== '' ? $this->name : (is_string($name) ? mb_substr($name, 0, 60) : '');
        $this->handle = $this->handle !== '' ? $this->handle : (is_string($handle) ? $handle : '');
    }

    public function navTitle(): string
    {
        return 'Welcome';
    }

    public function verify(): void
    {
        $code = preg_replace('/\s+/', '', $this->code) ?? '';

        if (strlen($code) < 6 || strlen($code) > 10) {
            $this->fieldErrors = ['code' => ['Enter the six-digit code from the email.']];

            return;
        }

        $result = $this->act(fn () => $this->koma()->verifyEmail($code));

        if ($result === null) {
            return;
        }

        $this->code = '';
        $this->haptic();

        if ($result['token'] !== null) {
            $this->finish($result['token']);

            return;
        }

        $this->step = $result['setup']['onboarded'] ? 'interests' : 'profile';
    }

    public function resend(): void
    {
        $message = $this->act(fn () => $this->koma()->resendEmailCode());

        if ($message !== null) {
            $this->say($message);
        }
    }

    public function saveProfile(): void
    {
        $form = [
            'name' => trim($this->name),
            'handle' => mb_strtolower(trim($this->handle)),
            'bio' => trim($this->bio),
            'pronouns' => trim($this->pronouns),
        ];

        $validator = Validator::make($form, [
            'name' => ['required', 'string', 'max:60'],
            'handle' => ['required', 'string', 'regex:/^[a-z0-9_.]{3,30}$/'],
            'bio' => ['nullable', 'string', 'max:160'],
            'pronouns' => ['nullable', 'string', 'max:30'],
        ], ['handle.regex' => 'Use 3 to 30 of a–z, 0–9, "_" and ".".']);

        if ($validator->fails()) {
            $this->fieldErrors = $validator->errors()->toArray();

            return;
        }

        $profile = $this->act(fn () => $this->koma()->saveProfile($form));

        if ($profile === null) {
            return;
        }

        session()->put('koma.handle', is_string($profile['handle'] ?? null) ? $profile['handle'] : $form['handle']);
        $this->step = 'interests';
    }

    public function toggleGenre(int $index): void
    {
        if (! isset($this->genres[$index])) {
            return;
        }

        if (in_array($index, $this->picked, true)) {
            $this->picked = array_values(array_diff($this->picked, [$index]));

            return;
        }

        if (count($this->picked) >= 12) {
            $this->say('Twelve is the most. Untick one first.');

            return;
        }

        $this->picked[] = $index;
    }

    public function saveInterests(): void
    {
        $genres = array_values(array_map(fn (int $index) => $this->genres[$index], array_filter($this->picked, fn (int $i) => isset($this->genres[$i]))));

        $result = $this->act(fn () => $this->koma()->saveInterests($genres));

        if ($result !== null) {
            $this->finish($result['token'], $result['user']['handle'] ?? null);
        }
    }

    /** Leaves the welcome steps for now: the setup token is revoked, and signing in comes back here. */
    public function signOut(): void
    {
        rescue(fn () => $this->koma()->signOut(), report: false);
        $this->dropAllDrafts();
        $this->tokens()->forget();
        session()->forget(['koma.setup', 'koma.handle']);
        $this->replace('/login', ['status' => 'Signed out. Sign in to finish setting up.']);
    }

    protected function partOfSetup(): bool
    {
        return true;
    }

    public function render(): View
    {
        return view('native.welcome');
    }

    private function finish(string $token, mixed $handle = null): void
    {
        if (! $this->swapToken($token)) {
            return;
        }

        if (is_string($handle) && $handle !== '') {
            session()->put('koma.handle', $handle);
        }

        $this->haptic();
        $this->replace('/');
    }

    private function finishedElsewhere(): void
    {
        try {
            $this->koma()->signOut();
        } catch (ApiFailed) {
            // Offline: the setup token runs out by itself within a day.
        }

        $this->tokens()->forget();
        session()->forget('koma.setup');
        $this->replace('/login', ['status' => 'Your account is ready. Sign in again to start.']);
    }
}
