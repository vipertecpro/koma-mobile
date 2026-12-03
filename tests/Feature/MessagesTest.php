<?php

namespace Tests\Feature;

use App\Native\Unread;
use App\NativeComponents\Conversation;
use App\NativeComponents\ConversationSettings;
use App\NativeComponents\Home;
use App\NativeComponents\Inbox;
use App\NativeComponents\NewGroup;
use App\NativeComponents\NewMessage;
use App\Services\AppLock;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Native\Mobile\Events\Alert\ButtonPressed;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

class MessagesTest extends TestCase
{
    private const API = 'api.koma.example/api/v1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn();
    }

    public function test_the_inbox_lists_conversations_and_puts_the_unread_count_on_the_tab(): void
    {
        Http::fake([self::API.'/conversations*' => Http::response($this->list([$this->card(5, 'ひかり', 2, 'こんにちは！')], ['inbox' => 2, 'requests' => 1]))]);

        Native::visit('/messages')
            ->assertSee('ひかり')
            ->assertSee('こんにちは！')
            ->assertSee('Requests · 1')
            ->assertHasTab('Messages')
            ->call('open', 0)
            ->assertNavigatedTo('/messages/5');

        $this->assertSame(3, session('koma.unread'));
    }

    public function test_home_keeps_the_messages_badge_current(): void
    {
        Http::fake([
            self::API.'/conversations/pulse' => Http::response(['version' => 'v9', 'unread' => ['inbox' => 120, 'requests' => 2]]),
            self::API.'/*' => Http::response(['data' => [], 'next' => null]),
        ]);

        Native::test(Home::class, data: [])->call('pulse');

        $this->assertSame(122, session('koma.unread'));
        $this->assertSame('99+', Unread::badge());
    }

    public function test_empty_folders_say_what_to_do_next(): void
    {
        Http::fake([self::API.'/conversations*' => Http::response($this->list([]))]);

        Native::visit('/messages')->assertSee('No messages yet')->tap('Message someone')->assertNavigatedTo('/messages/new');
        Native::visit('/messages')->call('showFolder', 1)->assertSet('folder', 'requests')->assertSee('No requests');
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'folder=requests'));
    }

    public function test_the_inbox_reloads_only_when_the_pulse_moves_or_the_app_comes_back(): void
    {
        Http::fake([
            self::API.'/conversations/pulse' => Http::sequence()
                ->push(['version' => 'v1', 'unread' => ['inbox' => 0, 'requests' => 0]])
                ->push(['version' => 'v1', 'unread' => ['inbox' => 0, 'requests' => 0]])
                ->push(['version' => 'v2', 'unread' => ['inbox' => 1, 'requests' => 0]])
                ->push(['version' => 'v2', 'unread' => ['inbox' => 1, 'requests' => 0]]),
            self::API.'/conversations?*' => Http::response($this->list([])),
        ]);

        $screen = Native::test(Inbox::class);
        $lists = fn () => Http::recorded()->filter(fn ($pair) => str_contains($pair[0]->url(), '/conversations?'))->count();

        $screen->call('tick'); // first pulse: version unknown, so one reload
        $this->assertSame(2, $lists());
        $screen->call('tick'); // same version: nothing
        $this->assertSame(2, $lists());
        $screen->call('tick'); // moved
        $this->assertSame(3, $lists());

        $this->travel(5)->minutes(); // the app was in the background
        $screen->call('tick');
        $this->assertSame(4, $lists());
    }

    public function test_polling_never_keeps_the_app_unlocked_and_stops_at_the_lock(): void
    {
        Http::fake([
            self::API.'/conversations/pulse' => Http::response(['version' => 'v1', 'unread' => ['inbox' => 0, 'requests' => 0]]),
            self::API.'/conversations?*' => Http::response($this->list([])),
        ]);
        app(AppLock::class)->enable();
        $screen = Native::test(Inbox::class);

        // Ticks while the phone sits there don't count as the fan being there.
        $this->travel(AppLock::IDLE - 5)->seconds();
        $screen->call('tick');
        $this->travel(10)->seconds();

        $sent = count(Http::recorded());
        $screen->call('tick')->assertReplacedWith('/locked');
        $this->assertCount($sent, Http::recorded());
    }

    public function test_a_conversation_shows_messages_oldest_first_and_marks_them_read(): void
    {
        Http::fake([
            self::API.'/conversations/5/read' => Http::response(['unread' => 0]),
            self::API.'/conversations/5*' => Http::response($this->apiConversation(5, [$this->message(12, 'مرحبا 👋', by: 12), $this->message(11, 'はじめまして', by: 12)])),
        ]);

        Native::visit('/messages/5')
            ->assertSee('はじめまして')
            ->assertSee('مرحبا 👋')
            ->assertSee('The start of your conversation')
            ->assertTabBarHidden();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/conversations/5/read') && $request['message_id'] === 12);
    }

    public function test_a_disappearing_message_leaves_an_open_conversation_when_its_time_is_up(): void
    {
        Http::fake([
            self::API.'/conversations/pulse' => Http::response(['version' => 'v1', 'unread' => ['inbox' => 0, 'requests' => 0]]),
            self::API.'/conversations/5/read' => Http::response(['unread' => 0]),
            self::API.'/conversations/5*' => Http::response($this->apiConversation(5, [
                [...$this->message(11, 'Gone by lunch', by: 12), 'expires_at' => now()->addMinute()->toIso8601String()],
                $this->message(12, 'Here to stay', by: 12),
            ], ['disappear_after' => 86400])),
        ]);

        $screen = Native::test(Conversation::class, params: ['chat' => 5])
            ->assertSee('Gone by lunch')
            ->assertSee('Here to stay');

        // The screen stays open past the message's time: the next tick drops it, as the server has.
        $this->travel(2)->minutes();
        $screen->call('tick')
            ->assertDontSee('Gone by lunch')
            ->assertSee('Here to stay');
    }

    public function test_a_send_carries_a_client_id_and_a_failed_one_stays_with_a_retry_using_the_same_id(): void
    {
        Http::fake([
            self::API.'/conversations/5/messages' => Http::sequence()
                ->pushFailedConnection()
                ->push(['id' => 13]),
            self::API.'/conversations/5/read' => Http::response(['unread' => 0]),
            self::API.'/conversations/5?after=11' => Http::response($this->apiConversation(5, [$this->message(13, 'See you at episode 5', by: 7)])),
            self::API.'/conversations/5*' => Http::response($this->apiConversation(5, [$this->message(11, 'Hi', by: 12)])),
        ]);

        $screen = Native::test(Conversation::class, params: ['chat' => 5])
            ->input('body', 'See you at episode 5')
            ->press('send')
            ->assertSet('body', '')
            ->assertSet('outbox.0.failed', true)
            ->assertSee('Not sent');

        // Kept for this account: opening the conversation again still shows it.
        Native::test(Conversation::class, params: ['chat' => 5])->assertSee('Not sent');

        $screen->call('resend', $this->outboxEntry(5)['n'])->assertSet('outbox', [])->assertSee('See you at episode 5');

        $ids = collect(Http::recorded())->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/messages'))->map(fn ($pair) => $pair[0]['client_id'])->values();
        $this->assertCount(2, $ids);
        $this->assertSame($ids[0], $ids[1]);
        $this->assertNull(session('koma.drafts.'.hash('sha256', 'mika').'.outbox.5'));
    }

    public function test_a_send_cut_off_mid_way_comes_back_with_a_retry_and_a_double_tap_deletes_only_one(): void
    {
        Http::fake([self::API.'/conversations/5*' => Http::response($this->apiConversation(5, []))]);
        $shelf = 'koma.drafts.'.hash('sha256', 'mika').'.outbox.5';
        session()->put($shelf, ['messages' => [
            ['client_id' => 'a', 'n' => 1, 'body' => 'First', 'failed' => false, 'reason' => null],
            ['client_id' => 'b', 'n' => 2, 'body' => 'Second', 'failed' => true, 'reason' => null],
        ]]);

        Native::test(Conversation::class, params: ['chat' => 5])
            ->assertSet('outbox.0.failed', true)
            ->call('discard', 1)
            ->call('discard', 1)
            ->assertSet('outbox.0.body', 'Second');
    }

    public function test_a_pulse_whose_reload_fails_is_tried_again_next_tick(): void
    {
        Http::fake([
            self::API.'/conversations/pulse' => Http::response(['version' => 'v2', 'unread' => ['inbox' => 1, 'requests' => 0]]),
            self::API.'/conversations*' => Http::sequence()
                ->push(['conversations' => [], 'next' => null, 'unread' => ['inbox' => 0, 'requests' => 0]])
                ->pushFailedConnection()
                ->whenEmpty(Http::response(['conversations' => [$this->card(9, 'Rin', 1, 'Hello')], 'next' => null, 'unread' => ['inbox' => 1, 'requests' => 0]])),
        ]);

        Native::visit('/messages')
            ->call('tick')
            ->assertSet('pulseVersion', '')
            ->call('tick')
            ->assertSet('pulseVersion', 'v2')
            ->assertSee('Rin');
    }

    public function test_a_send_refused_by_a_429_waits_and_says_why(): void
    {
        Http::fake([
            self::API.'/conversations/5/messages' => Http::response(['message' => 'Too many.'], 429, ['Retry-After' => '30']),
            self::API.'/conversations/5*' => Http::response($this->apiConversation(5, [])),
        ]);

        Native::test(Conversation::class, params: ['chat' => 5])
            ->assertSee('Say hello')
            ->input('body', 'one')->press('send')
            ->input('body', 'two')->press('send')
            ->assertSet('outbox.1.failed', true);

        Http::assertSentCount(2); // the load and the first send; the second waited on the phone
    }

    public function test_a_message_over_the_limit_is_stopped_on_the_phone(): void
    {
        Http::fake([self::API.'/conversations/5*' => Http::response($this->apiConversation(5, []))]);

        Native::test(Conversation::class, params: ['chat' => 5])
            ->input('body', str_repeat('漢', 2001))
            ->press('send')
            ->assertSet('fieldErrors.body.0', 'Messages hold up to 2,000 characters. This one has 2,001.')
            ->assertSet('outbox', []);
    }

    public function test_a_request_offers_accept_and_decline_and_is_not_marked_read(): void
    {
        Http::fake([
            self::API.'/conversations/6/acceptance' => Http::response(null, 204),
            self::API.'/conversations/6*' => Http::response($this->apiConversation(6, [$this->message(20, 'Hi! Loved your post', by: 30)], ['status' => 'request'])),
        ]);

        Native::visit('/messages/6')
            ->assertSee('wants to message you')
            ->assertDontSee('Send')
            ->press('decline')
            ->assertReplacedWith('/messages');

        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/read'));
    }

    public function test_a_conversation_the_fan_isnt_in_is_not_found(): void
    {
        Http::fake([self::API.'/conversations/9*' => Http::response(['message' => 'Not found.'], 404)]);

        Native::visit('/messages/9')->assertSee("This conversation isn't there, or you're no longer in it.");
    }

    public function test_a_new_message_starts_the_conversation_with_a_kept_client_id(): void
    {
        Http::fake([
            self::API.'/contacts' => Http::response(['contacts' => [$this->apiPerson(12, 'hikari')], 'limits' => ['body' => 2000, 'members' => 32]]),
            self::API.'/conversations' => Http::sequence()->push(['message' => 'Server error'], 500)->push($this->apiConversation(5, [])),
        ]);

        $screen = Native::test(NewMessage::class, data: ['to' => 'hikari'])
            ->assertSet('to', 'hikari')
            ->input('body', 'こんにちは')
            ->press('send')
            ->assertNoNavigation();

        $screen->press('send')->assertReplacedWith('/messages/5');

        $ids = collect(Http::recorded())->filter(fn ($pair) => str_ends_with($pair[0]->url(), '/conversations'))->map(fn ($pair) => $pair[0]['client_id'])->values();
        $this->assertSame($ids[0], $ids[1]);
    }

    public function test_a_new_message_needs_someone_and_something(): void
    {
        Http::fake([self::API.'/contacts' => Http::response(['contacts' => [], 'limits' => []])]);

        Native::test(NewMessage::class)->press('send')
            ->assertSet('fieldErrors.to.0', 'Choose someone, or type their @handle.')
            ->assertSet('fieldErrors.body.0', 'Write something first.');
    }

    public function test_a_new_group_is_made_from_people_the_fan_follows(): void
    {
        Http::fake([
            self::API.'/contacts' => Http::response(['contacts' => [$this->apiPerson(12, 'hikari'), $this->apiPerson(13, 'kai')], 'limits' => ['members' => 32]]),
            self::API.'/conversations' => Http::response($this->apiConversation(8, [], ['kind' => 'group', 'title' => 'Frieren club'])),
        ]);

        // The server takes 60 characters for a group name, so the phone stops the 61st first.
        Native::test(NewGroup::class)
            ->input('name', str_repeat('長', 61))
            ->call('toggle', 1)
            ->press('create')
            ->assertSee('Give the group a name of up to 60 characters.');
        Http::assertNotSent(fn (Request $request) => $request->method() === 'POST');

        Native::test(NewGroup::class)
            ->input('name', 'Frieren club')
            ->press('create')
            ->assertNativeCalled('Dialog.Toast')
            ->call('toggle', 1)
            ->press('create')
            ->assertReplacedWith('/messages/8');

        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && ($request->data()['handles'] ?? null) === ['kai'] && ($request->data()['name'] ?? null) === 'Frieren club');
    }

    public function test_admins_rename_set_the_timer_and_remove_after_confirming(): void
    {
        $group = ['kind' => 'group', 'name' => 'Frieren club', 'title' => 'Frieren club', 'role' => 'admin'];
        Http::fake([
            self::API.'/conversations/8/members/kai' => Http::response(null, 204),
            self::API.'/conversations/8*' => Http::response($this->apiConversation(8, [], $group)),
        ]);

        Native::test(ConversationSettings::class, params: ['chat' => 8])
            ->assertSee('Make admin')
            ->input('name', 'Frieren 葬送 club')->press('rename')
            ->call('setTimer', 1)
            ->call('askRemove', 1)
            ->emitNative(ButtonPressed::class, ['label' => 'Cancel', 'id' => 'remove-member'])
            ->call('askRemove', 1)
            ->emitNative(ButtonPressed::class, ['label' => 'Remove', 'id' => 'remove-member']);

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && ($request->data()['name'] ?? null) === 'Frieren 葬送 club');
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && ($request->data()['disappearing'] ?? null) === 'day');
        $this->assertSame(1, Http::recorded()->filter(fn ($pair) => $pair[0]->method() === 'DELETE')->count());
    }

    public function test_a_member_sees_no_admin_controls_and_can_leave(): void
    {
        Http::fake([
            self::API.'/conversations/8/members/mika' => Http::response(null, 204),
            self::API.'/conversations/8*' => Http::response($this->apiConversation(8, [], ['kind' => 'group', 'title' => 'Frieren club', 'role' => 'member'])),
        ]);

        Native::test(ConversationSettings::class, params: ['chat' => 8])
            ->assertDontSee('Make admin')
            ->assertDontSee('Rename')
            ->press('leave')
            ->emitNative(ButtonPressed::class, ['label' => 'Leave', 'id' => 'remove-member'])
            ->assertReplacedWith('/messages');
    }

    /** @return array<string, mixed> */
    private function list(array $conversations, array $unread = ['inbox' => 0, 'requests' => 0]): array
    {
        return ['folder' => 'inbox', 'conversations' => $conversations, 'next' => null, 'continues' => false, 'unread' => $unread, 'read_receipts' => true];
    }

    /** @return array<string, mixed> */
    private function card(int $id, string $title, int $unread, string $text): array
    {
        return ['id' => $id, 'kind' => 'direct', 'title' => $title, 'people' => [], 'members_count' => 2, 'unread' => $unread, 'status' => 'active', 'disappear_after' => null,
            'last' => ['id' => 1, 'by_me' => false, 'author' => $title, 'text' => $text, 'at' => now()->subMinutes(3)->toIso8601String()]];
    }

    /** @return array<string, mixed> */
    private function message(int $id, string $text, int $by): array
    {
        return ['id' => $id, 'author_id' => $by, 'by_me' => $by === 7, 'kind' => 'text', 'text' => $text, 'event' => null, 'at' => now()->toIso8601String(), 'expires_at' => null];
    }

    /** @return array<string, mixed> */
    private function apiConversation(int $id, array $messages, array $overrides = []): array
    {
        return [
            'id' => $id, 'kind' => 'direct', 'name' => null, 'title' => 'Hikari', 'role' => 'admin', 'status' => 'active',
            'members' => [
                ['person' => ['id' => 7, 'name' => 'Mika', 'handle' => 'mika', 'avatar_url' => null, 'verified' => false], 'role' => 'admin', 'status' => 'active', 'is_me' => true],
                ['person' => ['id' => 13, 'name' => 'Kai', 'handle' => 'kai', 'avatar_url' => null, 'verified' => false], 'role' => 'member', 'status' => 'active', 'is_me' => false],
            ],
            'people' => [['id' => 12, 'name' => 'Hikari', 'handle' => 'hikari', 'avatar_url' => null, 'verified' => false]],
            'members_count' => 2, 'disappear_after' => null, 'send_block' => null, 'read_receipts' => true,
            'messages' => $messages, 'next' => null, 'more' => false, 'window' => 'latest', 'seen' => [], 'read_message_id' => 0,
            ...$overrides,
        ];
    }

    /** @return array<string, mixed> */
    private function outboxEntry(int $chat): array
    {
        return session('koma.drafts.'.hash('sha256', 'mika').".outbox.{$chat}")['messages'][0];
    }
}
