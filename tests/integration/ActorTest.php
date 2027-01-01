<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Tests\integration;

use Carbon\Carbon;
use Datlechin\Anonymous\AnonymousUser;
use Flarum\Discussion\Discussion;
use Flarum\Discussion\Event as DiscussionEvent;
use Flarum\Extend;
use Flarum\Locale\TranslatorInterface;
use Flarum\Mentions\Job\SendMentionsNotificationsJob;
use Flarum\Notification\Job\SendEmailNotificationJob;
use Flarum\Notification\Job\SendNotificationsJob;
use Flarum\Notification\NotificationSyncer;
use Flarum\Post\Event as PostEvent;
use Flarum\Post\Post;
use Flarum\Realtime\Push\Jobs\SendTriggerJob;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\Testing\integration\TestCase;
use Flarum\User\User;
use FoF\Webhooks\Jobs\HandleEvent;
use Illuminate\Contracts\Events\Dispatcher;
use PHPUnit\Framework\Attributes\Test;

class ActorTest extends TestCase
{
    use RetrievesAuthorizedUsers;

    /** @var array<string, mixed> */
    public static array $seen = [];

    protected function setUp(): void
    {
        parent::setUp();

        static::$seen = [];

        $spy = new Extend\Event();

        foreach ([PostEvent\Posted::class, PostEvent\Revised::class, PostEvent\Hidden::class, PostEvent\Restored::class, DiscussionEvent\Started::class, DiscussionEvent\Renamed::class, DiscussionEvent\Hidden::class] as $event) {
            $spy->listen($event, function (object $event): void {
                static::$seen[$event::class][] = $event->actor?->id;
            });
        }

        // The spy comes first, as an extension that loads before this one would.
        $this->extend($spy, (new Extend\ServiceProvider())->register(RecordingQueueProvider::class));
        $this->extension('flarum-mentions', 'flarum-realtime', 'fof-webhooks', 'datlechin-anonymous');

        $now = Carbon::parse('2026-12-01');

        $this->prepareDatabase([
            User::class => [
                ['id' => 2, 'username' => 'secretivehana', 'email' => 'secretivehana@machine.local', 'is_email_confirmed' => 1, 'joined_at' => $now],
                ['id' => 3, 'username' => 'marco', 'email' => 'marco@machine.local', 'is_email_confirmed' => 1, 'joined_at' => $now],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'Help', 'created_at' => $now, 'last_posted_at' => $now, 'user_id' => 3, 'first_post_id' => 1, 'comment_count' => 1, 'participant_count' => 1],
            ],
            Post::class => [
                ['id' => 1, 'number' => 1, 'discussion_id' => 1, 'created_at' => $now, 'user_id' => 3, 'type' => 'comment', 'content' => '<t><p>Hi</p></t>'],
            ],
            'group_permission' => [
                ['permission' => 'postWithoutThrottle', 'group_id' => 3],
            ],
        ]);

        $this->setting('allow_renaming', '-1');
        $this->setting('allow_post_editing', '-1');
    }

    /** @return array<string, mixed> */
    protected function api(string $method, string $path, int $actor, array $data, int $status): array
    {
        $response = $this->send($this->request($method, $path, ['authenticatedAs' => $actor, 'json' => ['data' => $data]]));
        $body = (string) $response->getBody();

        $this->assertEquals($status, $response->getStatusCode(), $body);

        return json_decode($body, true)['data'] ?? [];
    }

    protected function reply(int $actor, bool $anonymous, int $discussion = 1, string $content = 'A reply'): array
    {
        return $this->api('POST', '/api/posts', $actor, [
            'type' => 'posts',
            'attributes' => ['content' => $content] + ($anonymous ? ['isAnonymous' => true] : []),
            'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => (string) $discussion]]],
        ], 201);
    }

    #[Test]
    public function listeners_of_other_extensions_never_get_the_author(): void
    {
        $post = $this->reply(2, true);
        $this->reply(2, false);

        $this->assertSame([null, 2], static::$seen[PostEvent\Posted::class]);

        $row = $this->database()->table('posts')->find($post['id']);
        $this->assertNull($row->user_id);
        $this->assertNull($row->ip_address);
        $this->assertEquals(2, $this->database()->table('anonymous_authors')->where('post_id', $post['id'])->value('user_id'));
    }

    #[Test]
    public function the_first_post_of_an_anonymous_discussion_is_anonymous(): void
    {
        $discussion = $this->api('POST', '/api/discussions', 2, [
            'type' => 'discussions',
            'attributes' => ['title' => 'A secret', 'content' => 'Something', 'isAnonymous' => true],
        ], 201);

        $row = $this->database()->table('discussions')->find($discussion['id']);

        $this->assertNull($row->user_id);
        $this->assertNull($row->last_posted_user_id);
        $this->assertNull($this->database()->table('posts')->find($row->first_post_id)->user_id);
        $this->assertSame([null], static::$seen[DiscussionEvent\Started::class]);
        $this->assertSame([null], static::$seen[PostEvent\Posted::class]);
        $this->assertEquals(1, $this->database()->table('anonymous_posts')->where('post_id', $row->first_post_id)->value('number'));
    }

    #[Test]
    public function a_failed_first_post_leaves_nothing_behind(): void
    {
        $this->extend((new Extend\Event())->listen(PostEvent\Posted::class, fn () => throw new \RuntimeException('no')));

        $response = $this->send($this->request('POST', '/api/discussions', ['authenticatedAs' => 2, 'json' => ['data' => [
            'type' => 'discussions', 'attributes' => ['title' => 'A secret', 'content' => 'Something', 'isAnonymous' => true],
        ]]]));

        $this->assertEquals(500, $response->getStatusCode());
        $this->assertEquals(1, $this->database()->table('discussions')->count());
        $this->assertEquals(0, $this->database()->table('anonymous_authors')->count());
    }

    #[Test]
    public function editing_does_not_name_the_author_even_in_queued_jobs(): void
    {
        $id = (int) $this->reply(2, true)['id'];

        $queue = $this->recordQueue();
        $queue->payloads = [];

        $post = Post::query()->findOrFail($id);
        $author = User::query()->findOrFail(2);
        $post->revise('Changed', $author)->save();

        $this->assertNull($post->fresh()->edited_user_id);
        $this->assertNotNull($post->fresh()->edited_at);

        foreach ($post->releaseEvents() as $event) {
            $this->app()->getContainer()->make(Dispatcher::class)->dispatch($event);
        }

        $this->assertSame([null], static::$seen[PostEvent\Revised::class]);
        $this->assertNotEmpty($queue->payloads);

        $restored = [];

        foreach ($queue->payloads as $payload) {
            $this->assertStringNotContainsString('secretivehana', $payload);

            $job = unserialize(json_decode($payload, true)['data']['command']);

            if ($job instanceof SendTriggerJob) {
                $restored[] = (fn () => $this->actor)->call($job);
            }
        }

        $this->assertCount(1, $restored);
        $this->assertInstanceOf(AnonymousUser::class, $restored[0]);
    }

    protected function recordQueue(): RecordingQueue
    {
        return $this->app()->getContainer()->make('flarum.queue.connection')->getDriver();
    }

    #[Test]
    public function webhooks_do_not_carry_the_author(): void
    {
        $this->prepareDatabase(['webhooks' => [
            ['id' => 1, 'service' => 'json', 'url' => 'https://127.0.0.1:9/hook', 'group_id' => 2, 'events' => json_encode([PostEvent\Posted::class])],
        ]]);

        $queue = $this->recordQueue();

        $this->reply(2, true);
        $anonymous = $queue->of(HandleEvent::class);
        $queue->payloads = [];

        $this->reply(2, false);
        $named = $queue->of(HandleEvent::class);

        $this->assertCount(1, $anonymous);
        $this->assertStringNotContainsString('secretivehana', $anonymous[0]);
        $this->assertStringContainsString('secretivehana', $named[0]);
    }

    #[Test]
    public function emails_use_the_anonymous_name(): void
    {
        $this->database()->table('users')->where('id', 3)->update(['preferences' => json_encode(['notify_postMentioned_email' => true, 'notify_userMentioned_email' => true])]);

        $this->reply(2, true, 1, '@"marco"#p1 thanks. Also @"secretivehana"#2');

        $queue = $this->recordQueue();

        foreach ($queue->of(SendMentionsNotificationsJob::class) as $payload) {
            unserialize(json_decode($payload, true)['data']['command'])->handle($this->app()->getContainer()->make(NotificationSyncer::class));
        }

        $mails = $queue->of(SendEmailNotificationJob::class);
        $this->assertNotEmpty($mails);

        foreach ($mails as $payload) {
            [$blueprint, $recipient] = (fn () => [$this->blueprint, $this->recipient])->call(unserialize(json_decode($payload, true)['data']['command']));

            $this->assertEquals(3, $recipient->id);
            $this->assertStringContainsString('Anonymous 1', $blueprint->getEmailSubject($this->app()->getContainer()->make(TranslatorInterface::class)));
        }

        foreach ($queue->of(SendNotificationsJob::class) as $payload) {
            unserialize(json_decode($payload, true)['data']['command'])->handle();
        }

        $rows = $this->database()->table('notifications')->get();
        $this->assertNotEmpty($rows);
        $this->assertSame([3], $rows->pluck('user_id')->map(intval(...))->unique()->values()->all());
        $this->assertSame([null], $rows->pluck('from_user_id')->unique()->values()->all());
    }

    #[Test]
    public function a_moderator_keeps_their_name_on_what_they_do(): void
    {
        $id = (int) $this->reply(2, true)['id'];

        $this->api('PATCH', "/api/posts/$id", 1, ['type' => 'posts', 'id' => (string) $id, 'attributes' => ['isHidden' => true]], 200);

        $this->assertEquals(1, $this->database()->table('posts')->find($id)->hidden_user_id);
        $this->assertSame([1], static::$seen[PostEvent\Hidden::class]);
    }
}
