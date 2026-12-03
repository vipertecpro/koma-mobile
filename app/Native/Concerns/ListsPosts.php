<?php

namespace App\Native\Concerns;

use App\Native\Ui;
use Native\Mobile\Attributes\On;
use Native\Mobile\Events\Alert\ButtonPressed;
use Native\Mobile\Facades\Dialog;

/**
 * A screen with a list of posts under it (Me, a profile, an episode's discussion): the first page,
 * "Older posts", and deleting one of the fan's own posts after asking.
 *
 * Posts are drawn by resources/views/native/partials/posts.blade.php.
 */
trait ListsPosts
{
    /** @var list<array<string, mixed>> */
    public array $posts = [];

    /** The cursor for the next page, or null at the end. */
    public ?int $older = null;

    /** The post the delete dialog is asking about. */
    public ?int $deleting = null;

    /**
     * One page of the screen's posts, before the cursor.
     *
     * @return array{posts: list<array<string, mixed>>, next: int|null}
     */
    abstract protected function fetchPosts(?int $before): array;

    protected function loadPosts(): void
    {
        $feed = $this->optional(fn () => $this->fetchPosts(null));

        // A refresh that fails keeps the posts already showing.
        if ($feed === null) {
            return;
        }

        $this->posts = $feed['posts'];
        $this->older = $feed['next'];
    }

    public function olderPosts(): void
    {
        if ($this->older === null) {
            return;
        }

        $feed = $this->optional(fn () => $this->fetchPosts($this->older));

        if ($feed === null) {
            $this->say("Older posts didn't load. Try again in a moment.");

            return;
        }

        $seen = array_column($this->posts, 'id');
        $this->posts = [...$this->posts, ...array_values(array_filter($feed['posts'], fn (array $post) => ! in_array($post['id'] ?? null, $seen, true)))];
        $this->older = $feed['next'];
    }

    /** @var array{url: string, alt: string}|null The picture open full screen. */
    public ?array $picture = null;

    /** A tap on a post's picture opens it full screen. */
    public function viewPicture(int $post, int $index): void
    {
        $line = collect($this->posts)->firstWhere('id', $post);

        // The same pictures, in the same order, as partials/post-card draws, so a tap opens the one tapped.
        $pictures = is_array($line) ? Ui::pictures($line) : [];
        $picture = $pictures[$index] ?? null;

        $url = is_array($picture) ? Ui::image($picture['url'] ?? null) : null;

        $this->picture = $url !== null
            ? ['url' => $url, 'alt' => is_string($picture['alt'] ?? null) ? $picture['alt'] : '']
            : null;
    }

    /** "Show anyway" on a covered spoiler: the post's own screen, asking the API to uncover it. */
    public function revealPost(int $id): void
    {
        if (collect($this->posts)->contains('id', $id)) {
            $this->navigate('/p/'.$id, ['show' => true]);
        }
    }

    public function closePicture(): void
    {
        $this->picture = null;
    }

    /** The bin on one of the fan's own posts: asks first, with the platform's own alert. */
    public function deletePost(int $id): void
    {
        $post = collect($this->posts)->firstWhere('id', $id);

        if (! is_array($post) || empty($post['is_own'])) {
            return;
        }

        $this->deleting = $id;

        Dialog::alert('Delete this post?', "It goes from Koma for everyone, comments and all. This can't be undone.", [
            ['label' => 'Keep', 'style' => 'cancel'],
            ['label' => 'Delete', 'style' => 'destructive'],
        ])->id('delete-post');
    }

    #[On(ButtonPressed::class)]
    public function deletePostAnswered(string $label, ?string $id = null): void
    {
        if ($id !== 'delete-post' || $this->deleting === null) {
            return;
        }

        $post = $this->deleting;
        $this->deleting = null;

        if ($label !== 'Delete') {
            return;
        }

        $deleted = $this->act(function () use ($post) {
            $this->koma()->deletePost($post);

            return true;
        });

        if ($deleted === true) {
            $this->posts = array_values(array_filter($this->posts, fn (array $line) => ($line['id'] ?? null) !== $post));
            $this->say('Your post is deleted.');
            $this->postDeleted($post);
        }
    }

    /** After the API deleted one of the fan's posts. The post's own screen leaves; lists stay. */
    protected function postDeleted(int $id): void
    {
        //
    }
}
