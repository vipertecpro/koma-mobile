<?php

namespace App\NativeComponents;

use App\Native\Concerns\ListsPosts;
use App\Native\Screen;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Native\Mobile\Attributes\On;
use Native\Mobile\Events\Alert\ButtonPressed;
use Native\Mobile\Facades\Dialog;

/**
 * One post and its discussion: comments newest first, each with the start of its thread, "More
 * replies" and "Older comments" by cursor, and a composer pinned above the keyboard.
 *
 * A covered spoiler stays covered (and so do its comments: answers give it away too) until the fan
 * taps "Show anyway"; from then on every call for this post asks the API to uncover it.
 */
class PostShow extends Screen
{
    use ListsPosts;

    public const MAX_COMMENT = 1000;

    public int $id = 0;

    /** The fan chose to read this post's spoilers. */
    public bool $reveal = false;

    /** @var list<array<string, mixed>> */
    public array $comments = [];

    public ?int $olderComments = null;

    /** What the fan is writing. */
    public string $body = '';

    public bool $spoiler = false;

    /** The comment the fan is answering, or null for a new comment on the post. */
    public ?int $replyingTo = null;

    public ?string $replyingToName = null;

    public bool $sending = false;

    public ?int $deletingComment = null;

    public function mount(): void
    {
        $this->id = (int) $this->param('post');
        $this->reveal = $this->reveal || $this->data('show') === true;

        $post = $this->load(fn () => $this->koma()->post($this->id, $this->reveal));

        if ($post === null) {
            return;
        }

        $this->posts = [$post];
        $this->loadComments();

        $draft = $this->draft($this->draftKey());
        if ($draft !== null && $this->body === '') {
            $this->body = (string) ($draft['body'] ?? '');
            $this->spoiler = (bool) ($draft['spoiler'] ?? false);
        }
    }

    public function refresh(): void
    {
        $this->mount();
    }

    public function navTitle(): string
    {
        return 'Post';
    }

    /** "Show anyway", here: the same screen, uncovered. */
    public function revealPost(int $id): void
    {
        if ($id === $this->id && ! $this->reveal) {
            $this->reveal = true;
            $this->mount();
        }
    }

    public function olderComments(): void
    {
        if ($this->olderComments === null) {
            return;
        }

        $page = $this->optional(fn () => $this->koma()->comments($this->id, $this->olderComments, $this->reveal));

        if ($page === null) {
            $this->say("Older comments didn't load. Try again in a moment.");

            return;
        }

        $seen = array_column($this->comments, 'id');
        $this->comments = [...$this->comments, ...array_values(array_filter($page['comments'], fn (array $c) => ! in_array($c['id'], $seen, true)))];
        $this->olderComments = $page['next'];
    }

    /** "More replies" under a thread: the replies after the last one shown. */
    public function moreReplies(int $thread): void
    {
        $index = $this->threadIndex($thread);

        if ($index === null) {
            return;
        }

        $replies = $this->comments[$index]['replies'] ?? [];
        $after = $replies === [] ? null : (int) end($replies)['id'];
        $page = $this->optional(fn () => $this->koma()->replies($thread, $after, $this->reveal));

        if ($page === null) {
            $this->say("Replies didn't load. Try again in a moment.");

            return;
        }

        $seen = array_column($replies, 'id');
        $this->comments[$index]['replies'] = [...$replies, ...array_values(array_filter($page['replies'], fn (array $r) => ! in_array($r['id'], $seen, true)))];
        $this->comments[$index]['replies_next'] = $page['next'];
    }

    public function replyTo(int $comment): void
    {
        $line = $this->findComment($comment);

        if ($line !== null) {
            $this->replyingTo = $comment;
            $this->replyingToName = (string) ($line['author']['name'] ?? $line['author']['handle'] ?? '');
        }
    }

    public function cancelReply(): void
    {
        $this->replyingTo = null;
        $this->replyingToName = null;
    }

    /** Every pause in typing keeps the draft. */
    public function updatedBody(string $value): void
    {
        $this->keepDraft($this->draftKey(), ['body' => $value, 'spoiler' => $this->spoiler]);
    }

    public function toggleSpoiler(bool $on = false): void
    {
        $this->spoiler = $on;
        $this->keepDraft($this->draftKey(), ['body' => $this->body, 'spoiler' => $this->spoiler]);
    }

    public function send(): void
    {
        if ($this->sending) {
            return;
        }

        $this->fieldErrors = [];
        $body = trim($this->body);
        $validator = Validator::make(['body' => $body], ['body' => ['required', 'string', 'max:'.self::MAX_COMMENT]], [
            'body.required' => 'Write something first.',
            'body.max' => 'Keep it under '.number_format(self::MAX_COMMENT).' characters.',
        ]);

        if ($validator->fails()) {
            $this->fieldErrors = $validator->errors()->toArray();

            return;
        }

        // Kept before sending: if the sign-in has expired, the words are still here after.
        $this->keepDraft($this->draftKey(), ['body' => $this->body, 'spoiler' => $this->spoiler]);
        $this->sending = true;
        $replyingTo = $this->replyingTo;
        $created = $this->act(fn () => $replyingTo !== null
            ? $this->koma()->reply($replyingTo, $body, $this->spoiler)
            : $this->koma()->comment($this->id, $body, $this->spoiler));
        $this->sending = false;

        if (! is_array($created)) {
            return;
        }

        $this->body = '';
        $this->spoiler = false;
        $this->dropDraft($this->draftKey());
        $this->bumpCount(1);
        $this->haptic();

        if ($replyingTo === null) {
            $this->comments = [[...$created, 'replies' => $created['replies'] ?? []], ...$this->comments];

            return;
        }

        $this->cancelReply();
        $this->moreReplies((int) ($created['parent_id'] ?? $replyingTo));
    }

    /** The bin on a comment the fan may delete: theirs, or any under their own post. */
    public function deleteComment(int $id): void
    {
        $line = $this->findComment($id);

        if ($line === null || empty($line['can_delete'])) {
            return;
        }

        $this->deletingComment = $id;

        Dialog::alert('Delete this comment?', empty($line['parent_id']) ? 'Its replies go with it.' : "This can't be undone.", [
            ['label' => 'Keep', 'style' => 'cancel'],
            ['label' => 'Delete', 'style' => 'destructive'],
        ])->id('delete-comment');
    }

    #[On(ButtonPressed::class)]
    public function deleteCommentAnswered(string $label, ?string $id = null): void
    {
        if ($id !== 'delete-comment' || $this->deletingComment === null) {
            return;
        }

        $comment = $this->deletingComment;
        $this->deletingComment = null;

        if ($label !== 'Delete') {
            return;
        }

        $deleted = $this->act(function () use ($comment) {
            $this->koma()->deleteComment($comment);

            return true;
        });

        if ($deleted !== true) {
            return;
        }

        $gone = 0;
        $this->comments = array_values(array_filter(array_map(function (array $thread) use ($comment, &$gone) {
            if ($thread['id'] === $comment) {
                $gone += 1 + (int) ($thread['replies_count'] ?? count($thread['replies'] ?? []));

                return null;
            }

            $before = count($thread['replies'] ?? []);
            $thread['replies'] = array_values(array_filter($thread['replies'] ?? [], fn (array $reply) => $reply['id'] !== $comment));
            if (count($thread['replies']) < $before) {
                $gone++;
                $thread['replies_count'] = max(0, (int) ($thread['replies_count'] ?? 0) - 1);
            }

            return $thread;
        }, $this->comments)));
        $this->bumpCount(-$gone);
        $this->say('The comment is deleted.');
    }

    public function hidesTabBar(): bool
    {
        return true;
    }

    public function render(): View
    {
        return view('native.post-show', ['post' => $this->posts[0] ?? null]);
    }

    protected function fetchPosts(?int $before): array
    {
        return ['posts' => $this->posts, 'next' => null];
    }

    protected function postDeleted(int $id): void
    {
        $this->dropDraft($this->draftKey());
        $this->replace('/me');
    }

    protected function missingMessage(): string
    {
        return "This post isn't on Koma any more, or it was never there.";
    }

    private function loadComments(): void
    {
        $page = $this->optional(fn () => $this->koma()->comments($this->id, null, $this->reveal));

        // A refresh that fails keeps the comments already showing.
        if ($page === null) {
            return;
        }

        $this->comments = $page['comments'];
        $this->olderComments = $page['next'];
    }

    private function draftKey(): string
    {
        return 'comment.'.$this->id;
    }

    private function bumpCount(int $by): void
    {
        if (isset($this->posts[0])) {
            $this->posts[0]['comments_count'] = max(0, (int) ($this->posts[0]['comments_count'] ?? 0) + $by);
        }
    }

    private function threadIndex(int $thread): ?int
    {
        foreach ($this->comments as $index => $comment) {
            if ($comment['id'] === $thread) {
                return $index;
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null A comment or a reply on this screen. */
    private function findComment(int $id): ?array
    {
        foreach ($this->comments as $comment) {
            if ($comment['id'] === $id) {
                return $comment;
            }

            foreach ($comment['replies'] ?? [] as $reply) {
                if ($reply['id'] === $id) {
                    return $reply;
                }
            }
        }

        return null;
    }
}
