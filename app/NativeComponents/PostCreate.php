<?php

namespace App\NativeComponents;

use App\Native\Screen;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Native\Mobile\Attributes\On;
use Native\Mobile\Events\Gallery\MediaSelected;
use Native\Mobile\Facades\Camera;

/**
 * Write a post: words, up to four pictures from the phone's library with a description each, and
 * the episode it's about when it was opened from one. A spoiler is covered for fans who haven't
 * seen that episode yet.
 *
 * Pictures: the gallery picker copies each one into the app's own Gallery folder. Only files that
 * are there, are images and are at most 10 MB are kept; the picker's location fields are never
 * read or sent, and the server re-encodes every picture, which strips any location in the file.
 * Once the post is up (or a picture is removed), the copy is deleted from the phone.
 *
 * What the fan writes is kept as a draft for this account until it's posted, so a lost connection
 * or an expired sign-in never loses it.
 */
class PostCreate extends Screen
{
    public const MAX_BODY = 2000;

    public const MAX_PICTURES = 4;

    public const MAX_ALT = 300;

    public const MAX_BYTES = 10 * 1024 * 1024;

    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/heic', 'image/heif', 'image/webp', 'image/gif'];

    public string $body = '';

    public bool $spoiler = false;

    /** @var list<array{path: string, alt: string}> */
    public array $pictures = [];

    public ?string $seriesSlug = null;

    public ?string $seriesTitle = null;

    public ?int $episode = null;

    /** The picture whose description sheet is open. */
    public ?int $describing = null;

    public string $alt = '';

    public bool $picking = false;

    public bool $sending = false;

    public function mount(): void
    {
        $series = $this->data('series');
        $episode = $this->data('episode');

        if (is_string($series) && preg_match('/^[A-Za-z0-9-]{1,120}$/', $series) === 1) {
            $detail = $this->load(fn () => $this->koma()->series($series));

            if ($detail === null) {
                return;
            }

            $this->seriesSlug = $series;
            $this->seriesTitle = (string) ($detail['series']['title'] ?? $series);
            $this->episode = is_int($episode) && $episode >= 1 && $episode <= 10000 ? $episode : null;
        }

        $draft = $this->draft($this->draftKey());
        if ($draft !== null) {
            $this->body = (string) ($draft['body'] ?? '');
            $this->spoiler = (bool) ($draft['spoiler'] ?? false);
            $this->pictures = array_values(array_filter(
                array_map(fn ($picture) => is_array($picture) ? $this->picture($picture['path'] ?? null, $picture['alt'] ?? '') : null, $draft['pictures'] ?? []),
            ));
        }
    }

    public function navTitle(): string
    {
        return 'New post';
    }

    public function updatedBody(): void
    {
        $this->keep();
    }

    public function toggleSpoiler(bool $on = false): void
    {
        $this->spoiler = $on;
        $this->keep();
    }

    /** "Add pictures": the phone's own picker, several at a time. */
    public function pickPictures(): void
    {
        if (count($this->pictures) >= self::MAX_PICTURES) {
            $this->say('A post can have '.self::MAX_PICTURES.' pictures.');

            return;
        }

        $this->picking = true;
        Camera::pickImages('images', true);
    }

    #[On(MediaSelected::class)]
    public function picked($success = false, $files = [], $count = 0): void
    {
        if (! $this->picking) {
            return;
        }

        $this->picking = false;

        if (! $success || ! is_array($files)) {
            return;
        }

        $refused = 0;

        foreach ($files as $file) {
            $picture = $this->picture(is_array($file) ? ($file['path'] ?? null) : $file, '');

            if ($picture === null) {
                $refused++;

                continue;
            }

            if (count($this->pictures) >= self::MAX_PICTURES) {
                $this->forget($picture['path']);
                $refused++;

                continue;
            }

            $this->pictures[] = $picture;
        }

        if ($refused > 0) {
            $this->say('Up to '.self::MAX_PICTURES.' pictures, each a photo of 10 MB or less.');
        }

        $this->keep();
    }

    public function removePicture(int $index): void
    {
        if (isset($this->pictures[$index])) {
            $this->forget($this->pictures[$index]['path']);
            array_splice($this->pictures, $index, 1);
            $this->keep();
        }
    }

    public function describe(int $index): void
    {
        if (isset($this->pictures[$index])) {
            $this->describing = $index;
            $this->alt = $this->pictures[$index]['alt'];
        }
    }

    public function saveDescription(): void
    {
        if ($this->describing !== null && isset($this->pictures[$this->describing])) {
            $this->pictures[$this->describing]['alt'] = mb_substr(trim($this->alt), 0, self::MAX_ALT);
            $this->keep();
        }

        $this->closeDescription();
    }

    public function closeDescription(): void
    {
        $this->describing = null;
        $this->alt = '';
    }

    public function publish(): void
    {
        if ($this->sending) {
            return;
        }

        $this->fieldErrors = [];
        $validator = Validator::make(
            ['body' => trim($this->body), 'pictures' => $this->pictures],
            [
                'body' => ['nullable', 'string', 'max:'.self::MAX_BODY, 'required_without:pictures'],
                'pictures' => ['array', 'max:'.self::MAX_PICTURES],
                'pictures.*.alt' => ['nullable', 'string', 'max:'.self::MAX_ALT],
            ],
            [
                'body.required_without' => 'Write something or add a picture.',
                'body.max' => 'Keep it under '.number_format(self::MAX_BODY).' characters.',
            ],
        );

        if ($validator->fails()) {
            $this->fieldErrors = $validator->errors()->toArray();

            return;
        }

        // A picture deleted from the phone since it was picked is dropped, not sent broken.
        $this->pictures = array_values(array_filter(array_map(fn (array $p) => $this->picture($p['path'], $p['alt']), $this->pictures)));
        $this->keep();
        $this->sending = true;

        $post = $this->act(fn () => $this->koma()->publish(
            trim($this->body),
            array_column($this->pictures, 'path'),
            array_column($this->pictures, 'alt'),
            $this->seriesSlug,
            $this->episode,
            $this->spoiler,
        ));

        $this->sending = false;

        if (! is_array($post) || ! is_int($post['id'] ?? null)) {
            return;
        }

        foreach ($this->pictures as $picture) {
            $this->forget($picture['path']);
        }

        $this->pictures = [];
        $this->body = '';
        $this->dropDraft($this->draftKey());
        $this->haptic();
        $this->replace('/p/'.$post['id']);
    }

    public function hidesTabBar(): bool
    {
        return true;
    }

    public function render(): View
    {
        return view('native.post-create');
    }

    /**
     * A picked file, if it is one: in the picker's Gallery folder, an image, and not too big.
     *
     * @return array{path: string, alt: string}|null
     */
    private function picture(mixed $path, mixed $alt): ?array
    {
        $real = is_string($path) && $path !== '' ? realpath($path) : false;

        if ($real === false || ! is_file($real) || basename(dirname($real)) !== 'Gallery') {
            return null;
        }

        $size = filesize($real);
        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($real);

        if ($size === false || $size === 0 || $size > self::MAX_BYTES || ! in_array($type, self::IMAGE_TYPES, true)) {
            return null;
        }

        return ['path' => $real, 'alt' => mb_substr(is_string($alt) ? $alt : '', 0, self::MAX_ALT)];
    }

    /** Deletes the picker's copy of a picture: the fan's photos don't linger in the app. */
    private function forget(string $path): void
    {
        self::discardCopy($path);
    }

    /** Deletes a file only if it is one of the picker's copies, in its Gallery folder. */
    public static function discardCopy(mixed $path): void
    {
        $real = is_string($path) && $path !== '' ? realpath($path) : false;

        if ($real !== false && is_file($real) && basename(dirname($real)) === 'Gallery') {
            @unlink($real);
        }
    }

    private function keep(): void
    {
        $this->keepDraft($this->draftKey(), ['body' => $this->body, 'spoiler' => $this->spoiler, 'pictures' => $this->pictures]);
    }

    private function draftKey(): string
    {
        return 'post.'.($this->seriesSlug ?? 'any').'.'.($this->episode ?? 0);
    }
}
