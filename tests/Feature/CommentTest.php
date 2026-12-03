<?php

namespace Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Events\Alert\ButtonPressed;
use Native\Mobile\Testing\Native;
use Native\Mobile\Testing\TestableComponent;
use Tests\TestCase;

class CommentTest extends TestCase
{
    public function test_the_post_screen_shows_its_comments_and_their_threads(): void
    {
        Http::fake([
            'api.koma.example/api/v1/posts/7/comments*' => Http::response([
                'comments' => [$this->apiComment(40, replies: [$this->apiComment(41, parent: 40, body: 'Same here.')], repliesNext: 41)],
                'next' => 39,
            ]),
            'api.koma.example/api/v1/posts/7*' => Http::response($this->apiPost(7)),
        ]);

        $screen = $this->post7()
            ->assertSee('That ending!')
            ->assertSee('2 comments')
            ->assertSee('This is exactly how I felt watching it.')
            ->assertSee('Same here.')
            ->assertSee('More replies')
            ->assertSee('Older comments');

        $this->assertSame('https://api.koma.example/storage/avatars/12-hikari.jpg', $screen->get('comments')[0]['author']['avatar_url']);
        $this->assertSame('https://api.koma.example/storage/avatars/12-hikari.jpg', $screen->get('comments')[0]['replies'][0]['author']['avatar_url']);
    }

    public function test_more_of_a_thread_and_older_comments_are_asked_for_by_cursor(): void
    {
        Http::fake([
            'api.koma.example/api/v1/comments/40/replies*' => Http::response([
                'thread' => 40,
                'replies' => [$this->apiComment(43, parent: 40, body: 'Third reply')],
                'next' => null,
            ]),
            'api.koma.example/api/v1/posts/7/comments?before=39' => Http::response(['comments' => [$this->apiComment(30, body: 'An older one')], 'next' => null]),
            'api.koma.example/api/v1/posts/7/comments*' => Http::response([
                'comments' => [$this->apiComment(40, replies: [$this->apiComment(42, parent: 40)], repliesNext: 42)],
                'next' => 39,
            ]),
            'api.koma.example/api/v1/posts/7*' => Http::response($this->apiPost(7)),
        ]);

        $this->post7()
            ->tap('More replies')
            ->assertSee('Third reply')
            ->assertDontSee('More replies')
            ->tap('Older comments')
            ->assertSee('An older one')
            ->assertDontSee('Older comments');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/comments/40/replies?after=42');
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/posts/7/comments?before=39');
    }

    public function test_a_comment_goes_to_the_api_and_shows_at_the_top(): void
    {
        Http::fake([
            'api.koma.example/api/v1/posts/7/comments' => fn (Request $request) => $request->method() === 'POST'
                ? Http::response($this->apiComment(44, body: 'Same! I was not ready.'))
                : Http::response(['comments' => [], 'next' => null]),
            'api.koma.example/api/v1/posts/7*' => Http::response($this->apiPost(7)),
        ]);

        $this->signIn('koma_mine');
        $screen = $this->post7(signIn: false)
            ->input('body', 'Same! I was not ready.')
            ->call('toggleSpoiler', true)
            ->tap('Send')
            ->assertSet('body', '')
            ->assertSee('Same! I was not ready.')
            ->assertSee('3 comments');

        $this->assertSame(44, $screen->get('comments')[0]['id']);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://api.koma.example/api/v1/posts/7/comments'
            && $request->hasHeader('Authorization', 'Bearer koma_mine')
            && $request['body'] === 'Same! I was not ready.'
            && $request['spoiler'] === true);
    }

    public function test_a_reply_goes_to_the_comment_it_answers_and_joins_its_thread(): void
    {
        Http::fake([
            'api.koma.example/api/v1/comments/41/replies' => Http::response($this->apiComment(45, parent: 40, body: '@hikari Right?!')),
            'api.koma.example/api/v1/comments/40/replies*' => Http::response([
                'thread' => 40,
                'replies' => [$this->apiComment(45, parent: 40, body: '@hikari Right?!')],
                'next' => null,
            ]),
            'api.koma.example/api/v1/posts/7/comments*' => Http::response([
                'comments' => [$this->apiComment(40, replies: [$this->apiComment(41, parent: 40)])],
                'next' => null,
            ]),
            'api.koma.example/api/v1/posts/7*' => Http::response($this->apiPost(7)),
        ]);

        $this->post7()
            ->call('replyTo', 41)
            ->assertSee('Replying to Hikari Sato')
            ->input('body', '@hikari Right?!')
            ->tap('Send')
            ->assertSet('replyingTo', null)
            ->assertSee('@hikari Right?!');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/comments/41/replies'
            && $request['body'] === '@hikari Right?!'
            && $request['spoiler'] === false);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.koma.example/api/v1/comments/40/replies?after=41');
    }

    public function test_the_apis_reason_for_refusing_a_comment_is_said_and_the_words_stay(): void
    {
        Http::fake([
            'api.koma.example/api/v1/posts/7/comments' => fn (Request $request) => $request->method() === 'POST'
                ? Http::response(['message' => 'Invalid', 'errors' => ['body' => ['Write something first.']]], 422)
                : Http::response(['comments' => [], 'next' => null]),
            'api.koma.example/api/v1/posts/7*' => Http::response($this->apiPost(7)),
        ]);

        $this->post7()
            ->input('body', "\u{202E}")
            ->tap('Send')
            ->assertSee('Write something first.')
            ->assertSet('body', "\u{202E}");
    }

    public function test_an_empty_or_too_long_comment_never_reaches_the_api(): void
    {
        Http::fake([
            'api.koma.example/api/v1/posts/7/comments*' => Http::response(['comments' => [], 'next' => null]),
            'api.koma.example/api/v1/posts/7*' => Http::response($this->apiPost(7)),
        ]);

        $this->post7()
            ->tap('Send')
            ->assertSee('Write something first.')
            ->input('body', str_repeat('あ', 1001))
            ->tap('Send')
            ->assertSee('Keep it under 1,000 characters.');

        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');
    }

    public function test_deleting_a_comment_asks_first_and_takes_its_replies_too(): void
    {
        Http::fake([
            'api.koma.example/api/v1/comments/40' => Http::response(['deleted' => true]),
            'api.koma.example/api/v1/posts/7/comments*' => Http::response([
                'comments' => [[...$this->apiComment(40, replies: [$this->apiComment(41, parent: 40)]), 'can_delete' => true]],
                'next' => null,
            ]),
            'api.koma.example/api/v1/posts/7*' => Http::response($this->apiPost(7)),
        ]);

        $screen = $this->post7()
            ->call('deleteComment', 40)
            ->assertNativeCalled('Dialog.Alert');

        // "Keep" leaves it alone.
        $screen->emitNative(ButtonPressed::class, ['label' => 'Keep', 'id' => 'delete-comment']);
        Http::assertNotSent(fn (Request $request) => $request->method() === 'DELETE');

        $screen->call('deleteComment', 40)
            ->emitNative(ButtonPressed::class, ['label' => 'Delete', 'id' => 'delete-comment'])
            ->assertSet('comments', [])
            ->assertSee('Comments');

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
            && $request->url() === 'https://api.koma.example/api/v1/comments/40');
    }

    public function test_a_comment_the_fan_may_not_delete_is_left_alone(): void
    {
        Http::fake([
            'api.koma.example/api/v1/posts/7/comments*' => Http::response(['comments' => [$this->apiComment(40)], 'next' => null]),
            'api.koma.example/api/v1/posts/7*' => Http::response($this->apiPost(7)),
        ]);

        $this->post7()->assertDontSee('Delete')->call('deleteComment', 40)->assertNativeNotCalled('Dialog.Alert');
    }

    private function post7(bool $signIn = true): TestableComponent
    {
        if ($signIn) {
            $this->signIn();
        }

        return Native::visit('/p/7');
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
    private function apiComment(int $id, ?int $parent = null, array $replies = [], ?int $repliesNext = null, string $body = 'This is exactly how I felt watching it.'): array
    {
        return [
            'id' => $id,
            'post_id' => 7,
            'parent_id' => $parent,
            'author' => ['name' => 'Hikari Sato', 'handle' => 'hikari', 'avatar_url' => '/storage/avatars/12-hikari.jpg', 'verified' => false],
            'body' => $body,
            'spoiler' => false,
            'covered' => false,
            'posted_at' => '2026-12-03T10:05:00Z',
            'is_own' => false,
            'can_delete' => false,
            'removed' => null,
            'replies_count' => count($replies) + ($repliesNext !== null ? 1 : 0),
            'replies' => $replies,
            'replies_next' => $repliesNext,
        ];
    }
}
