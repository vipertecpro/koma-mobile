<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CommentTest extends TestCase
{
    public function test_the_post_screen_loads_its_comments_after_the_post(): void
    {
        Http::fake([
            'api.koma.example/api/v1/posts/7/comments*' => Http::response([
                'comments' => [$this->apiComment(40, replies: [$this->apiComment(41, parent: 40)])],
                'next' => 39,
            ]),
            'api.koma.example/api/v1/posts/7*' => Http::response($this->apiPost(7)),
        ]);

        $this->signIn()
            ->get('/p/7')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('posts/Show')
                ->where('post.comments_count', 2)
                ->missing('discussion')
                ->missing('thread')
                ->loadDeferredProps(fn (Assert $reload) => $reload
                    ->where('discussion.comments.0.id', 40)
                    ->where('discussion.comments.0.author.avatar_url', 'https://api.koma.example/storage/avatars/12-hikari.jpg')
                    ->where('discussion.comments.0.replies.0.id', 41)
                    ->where('discussion.comments.0.replies.0.author.avatar_url', 'https://api.koma.example/storage/avatars/12-hikari.jpg')
                    ->where('discussion.next', 39)
                )
            );
    }

    public function test_more_of_a_thread_and_older_comments_are_asked_for_by_cursor(): void
    {
        Http::fake([
            'api.koma.example/api/v1/comments/40/replies*' => Http::response([
                'thread' => 40,
                'replies' => [$this->apiComment(43, parent: 40)],
                'next' => null,
            ]),
            'api.koma.example/api/v1/posts/7/comments*' => Http::response(['comments' => [], 'next' => null]),
            'api.koma.example/api/v1/posts/7*' => Http::response($this->apiPost(7)),
        ]);

        $this->signIn()
            ->get('/p/7?show=1&thread=40&after=42')
            ->assertInertia(fn (Assert $page) => $page
                ->reloadOnly('thread', fn (Assert $reload) => $reload
                    ->where('thread.thread', 40)
                    ->where('thread.replies.0.id', 43)
                )
                ->reloadOnly('discussion', fn (Assert $reload) => $reload->where('discussion.comments', []))
            );

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/comments/40/replies?after=42&show=1');
    }

    public function test_a_comment_goes_to_the_api_and_the_fan_returns_to_the_post(): void
    {
        Http::fake([
            'api.koma.example/api/v1/posts/7/comments' => Http::response($this->apiComment(44)),
        ]);

        $this->signIn('koma_mine')
            ->post('/p/7/comments?show=1', ['body' => 'Same! I was not ready.', 'spoiler' => '1'])
            ->assertRedirect('/p/7?show=1');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.koma.example/api/v1/posts/7/comments'
            && $request->hasHeader('Authorization', 'Bearer koma_mine')
            && $request['body'] === 'Same! I was not ready.'
            && $request['spoiler'] === true);
    }

    public function test_a_reply_goes_to_the_comment_it_answers(): void
    {
        Http::fake([
            'api.koma.example/api/v1/comments/41/replies' => Http::response($this->apiComment(45, parent: 40)),
        ]);

        $this->signIn()
            ->post('/p/7/comments/41/replies?after=44', ['body' => '@hikari Right?!'])
            ->assertRedirect('/p/7?thread=40&after=44');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/comments/41/replies'
            && $request['body'] === '@hikari Right?!'
            && $request['spoiler'] === false);
    }

    public function test_the_apis_reason_for_refusing_a_comment_comes_back_to_the_composer(): void
    {
        Http::fake([
            'api.koma.example/api/v1/posts/7/comments' => Http::response([
                'message' => 'Invalid',
                'errors' => ['body' => ['Write something first.']],
            ], 422),
        ]);

        $this->signIn()
            ->from('/p/7')
            ->post('/p/7/comments', ['body' => "\u{202E}"])
            ->assertRedirect('/p/7')
            ->assertSessionHasErrors(['body' => 'Write something first.']);
    }

    public function test_an_empty_comment_never_reaches_the_api(): void
    {
        Http::fake();

        $this->signIn()
            ->from('/p/7')
            ->post('/p/7/comments', ['body' => ''])
            ->assertRedirect('/p/7')
            ->assertSessionHasErrors(['body']);

        Http::assertNothingSent();
    }

    public function test_deleting_a_comment_returns_to_its_post(): void
    {
        Http::fake([
            'api.koma.example/api/v1/comments/40' => Http::response(['deleted' => true]),
        ]);

        $this->signIn()->delete('/p/7/comments/40')->assertRedirect('/p/7');

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === 'https://api.koma.example/api/v1/comments/40');
    }

    /** @return array<string, mixed> */
    private function apiPost(int $id): array
    {
        return [
            'id' => $id,
            'author' => ['name' => 'Hikari Sato', 'handle' => 'hikari', 'avatar_url' => null, 'verified' => false],
            'body' => 'That ending!',
            'pictures' => [],
            'pictures_count' => 0,
            'series' => null,
            'episode' => null,
            'spoiler' => false,
            'covered' => false,
            'posted_at' => '2026-12-03T10:00:00Z',
            'is_own' => false,
            'removed' => null,
            'comments_count' => 2,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $replies
     * @return array<string, mixed>
     */
    private function apiComment(int $id, ?int $parent = null, array $replies = []): array
    {
        return [
            'id' => $id,
            'post_id' => 7,
            'parent_id' => $parent,
            'author' => ['name' => 'Hikari Sato', 'handle' => 'hikari', 'avatar_url' => '/storage/avatars/12-hikari.jpg', 'verified' => false],
            'body' => 'This is exactly how I felt watching it.',
            'spoiler' => false,
            'covered' => false,
            'posted_at' => '2026-12-03T10:05:00Z',
            'is_own' => false,
            'can_delete' => false,
            'removed' => null,
            'replies_count' => count($replies),
            'replies' => $replies,
            'replies_next' => null,
        ];
    }
}
