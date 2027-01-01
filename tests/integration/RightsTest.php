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

use Datlechin\Anonymous\AnonymousLabels;
use Flarum\Notification\Job\SendNotificationsJob;
use Flarum\Post\PostCreationThrottler;
use Flarum\Tags\Tag;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

class RightsTest extends AnonymousTestCase
{
    protected array $defaultTags = [1];

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepareDatabase([
            Tag::class => [
                ['id' => 1, 'name' => 'Open', 'slug' => 'open', 'position' => null, 'is_restricted' => false],
                ['id' => 2, 'name' => 'Named', 'slug' => 'named', 'position' => 1, 'is_restricted' => true],
                ['id' => 3, 'name' => 'Secrets', 'slug' => 'secrets', 'position' => 2, 'is_restricted' => true],
            ],
            'group_permission' => array_map(fn (string $permission): array => ['permission' => $permission, 'group_id' => 3], [
                'tag2.viewForum', 'tag2.startDiscussion', 'tag2.discussion.reply', 'tag2.discussion.startWithoutApproval', 'tag2.discussion.replyWithoutApproval',
                'tag3.viewForum', 'tag3.startDiscussion', 'tag3.discussion.reply', 'tag3.discussion.startWithoutApproval', 'tag3.discussion.replyWithoutApproval',
                'tag3.discussion.startAnonymously', 'tag3.discussion.replyAnonymously',
            ]),
        ]);
    }

    #[Test]
    #[TestWith([[1], 201])]
    #[TestWith([[2], 422])]
    #[TestWith([[3], 201])]
    #[TestWith([[1, 2], 422])]
    public function starting_anonymously_follows_the_tags(array $tags, int $status): void
    {
        $this->start(self::HANA, true, $tags, $status);

        $this->assertEquals($status === 201 ? 2 : 1, $this->database()->table('discussions')->count());
    }

    #[Test]
    public function without_the_permission_nothing_is_posted(): void
    {
        $this->app();
        $this->withoutPermission('discussion.startAnonymously');
        $this->withoutPermission('discussion.replyAnonymously');

        $this->start(self::HANA, true, [1], 422);
        $this->reply(self::HANA, true, 1, 'x', 422);
        $this->assertEquals(1, $this->database()->table('posts')->count());

        $this->assertFalse($this->api('GET', '/api/discussions/1', self::HANA)['data']['attributes']['canReplyAnonymously']);
        $this->assertTrue($this->api('GET', '/api', self::HANA)['data']['attributes']['canStartDiscussionAnonymously']);
        $this->withoutPermission('tag3.discussion.startAnonymously');
        $this->assertFalse($this->api('GET', '/api', self::HANA)['data']['attributes']['canStartDiscussionAnonymously']);
    }

    #[Test]
    public function whoever_started_anonymously_can_go_on_that_way(): void
    {
        $this->app();
        $this->withoutPermission('discussion.replyAnonymously');
        $id = (int) $this->start(self::HANA)['id'];

        $this->assertSame(1, $this->reply(self::HANA, true, $id)['attributes']['anonymousNumber']);
        $this->reply(self::MARCO, true, $id, 'x', 422);
    }

    #[Test]
    public function numbers_tell_people_apart_within_a_discussion(): void
    {
        $id = (int) $this->start(self::HANA)['id'];

        $this->assertSame(2, $this->reply(self::MARCO, true, $id)['attributes']['anonymousNumber']);
        $this->assertSame(1, $this->reply(self::HANA, true, $id)['attributes']['anonymousNumber']);
        $this->assertSame(1, $this->reply(self::HANA, true)['attributes']['anonymousNumber']);

        $posts = $this->api('GET', "/api/posts?filter[discussion]=$id", self::MARCO)['data'];
        $this->assertSame([1, 2, 1], array_map(fn (array $post): ?int => $post['attributes']['anonymousNumber'], $posts));
        $this->assertSame([false, true, false], array_map(fn (array $post): bool => isset($post['attributes']['isOwnAnonymous']), $posts));

        $discussion = $this->api('GET', "/api/discussions/$id", self::MARCO)['data']['attributes'];
        $this->assertTrue($discussion['isAnonymous']);
        $this->assertSame([1, 1], [$discussion['anonymousNumber'], $discussion['lastPostedAnonymousNumber']]);
        $this->assertTrue($discussion['hasPostedAnonymously']);

        $this->reply(self::MARCO, false, $id);
        $this->assertFalse($this->api('GET', "/api/discussions/$id", self::MARCO)['data']['attributes']['lastPostedAnonymously']);
        $this->assertTrue($this->api('GET', "/api/discussions/$id", self::HANA)['data']['attributes']['lastPostedAnonymously']);
    }

    #[Test]
    public function the_author_can_edit_hide_and_restore(): void
    {
        $id = (int) $this->reply(self::HANA, true)['id'];

        $this->patch('posts', $id, self::MARCO, ['content' => 'Mine now'], 403);
        $this->assertSame('Changed', $this->patch('posts', $id, self::HANA, ['content' => 'Changed'])['attributes']['content']);
        $this->assertNull($this->row('posts', $id)->edited_user_id);

        $this->patch('posts', $id, self::HANA, ['isHidden' => true]);
        $row = $this->row('posts', $id);
        $this->assertNotNull($row->hidden_at);
        $this->assertNull($row->hidden_user_id);
        $this->assertEquals(1, $this->database()->table('anonymous_authors')->where('post_id', $id)->value('hid_post'));
    }

    #[Test]
    public function the_author_cannot_undo_a_moderator(): void
    {
        $id = (int) $this->start(self::HANA)['id'];
        $post = (int) $this->row('discussions', $id)->first_post_id;

        $this->patch('discussions', $id, self::HANA, ['isHidden' => true]);
        $this->assertNull($this->row('discussions', $id)->hidden_user_id);
        $this->patch('discussions', $id, self::HANA, ['isHidden' => false]);
        $this->assertNull($this->row('discussions', $id)->hidden_at);

        $this->patch('discussions', $id, self::MODERATOR, ['isHidden' => true]);
        $this->patch('discussions', $id, self::HANA, ['isHidden' => false], 403);
        $this->assertNotNull($this->row('discussions', $id)->hidden_at);
        $this->assertNotNull($post);
    }

    #[Test]
    public function renaming_does_not_name_the_starter_even_in_a_restricted_tag(): void
    {
        $id = (int) $this->start(self::HANA, true, [3])['id'];

        $this->patch('discussions', $id, self::MARCO, ['title' => 'Not mine'], 403);
        $this->patch('discussions', $id, self::HANA, ['title' => 'Another title']);

        $event = $this->database()->table('posts')->where('type', 'discussionRenamed')->first();
        $this->assertNull($event->user_id);
        $this->assertEquals(1, $this->database()->table('anonymous_posts')->where('post_id', $event->id)->value('number'));
    }

    #[Test]
    public function a_starter_cannot_delete_a_discussion_with_anonymous_replies(): void
    {
        $this->assertTrue($this->api('GET', '/api/discussions/1', self::MARCO)['data']['attributes']['canHide']);
        $this->reply(self::HANA, true);

        $this->assertEquals(1, $this->row('discussions', 1)->participant_count);
        $this->patch('discussions', 1, self::MARCO, ['isHidden' => true], 403);
        $this->patch('discussions', 1, self::MODERATOR, ['isHidden' => true]);

        $id = (int) $this->start(self::HANA)['id'];
        $this->assertTrue($this->api('GET', "/api/discussions/$id", self::HANA)['data']['attributes']['canHide']);
        $this->reply(self::MARCO, false, $id);
        $this->patch('discussions', $id, self::HANA, ['isHidden' => true], 403);
    }

    #[Test]
    public function the_author_cannot_like_flag_or_tag_their_own(): void
    {
        $id = (int) $this->start(self::HANA)['id'];
        $post = (int) $this->row('discussions', $id)->first_post_id;

        $this->patch('posts', $post, self::HANA, ['isLiked' => true], 403);
        $this->patch('posts', $post, self::MARCO, ['isLiked' => true]);

        $own = $this->api('GET', "/api/posts/$post", self::HANA)['data']['attributes'];
        $this->assertFalse($own['canLike']);
        $this->assertFalse($own['canFlag']);

        $this->assertFalse($this->api('GET', "/api/discussions/$id", self::HANA)['data']['attributes']['canTag']);
    }

    #[Test]
    public function posting_too_fast_is_still_noticed(): void
    {
        $this->app();
        $this->withoutPermission('postWithoutThrottle');
        PostCreationThrottler::$timeout = 10;

        $this->reply(self::HANA, true);
        $this->reply(self::HANA, true, 1, 'Again', 429);
        $this->reply(self::HANA, false, 1, 'By name', 429);
        $this->reply(self::MARCO, true);
    }

    #[Test]
    public function the_author_sees_their_post_while_it_waits_for_approval(): void
    {
        $this->app();
        $this->withoutPermission('discussion.replyWithoutApproval');
        $this->withoutPermission('discussion.startWithoutApproval');

        $id = (int) $this->reply(self::HANA, true)['id'];
        $discussion = (int) $this->start(self::HANA)['id'];

        $this->api('GET', "/api/posts/$id", self::HANA);
        $this->api('GET', "/api/posts/$id", self::MARCO, [], 404);
        $this->api('GET', "/api/discussions/$discussion", self::HANA);
        $this->api('GET', "/api/discussions/$discussion", self::MARCO, [], 404);

        $this->patch('posts', $id, self::MODERATOR, ['isApproved' => true]);
        $this->api('GET', "/api/posts/$id", self::MARCO);
        $this->assertNull($this->row('posts', $id)->user_id);
    }

    #[Test]
    public function the_author_hears_about_replies(): void
    {
        $id = (int) $this->reply(self::HANA, true)['id'];

        $this->reply(self::MARCO, false, 1, "@\"[deleted]\"#p$id hello");
        $this->reply(self::HANA, true, 1, "@\"[deleted]\"#p$id me again");

        $this->queue()->run($this->app()->getContainer(), SendNotificationsJob::class);

        $rows = $this->database()->table('notifications')->where('type', 'postMentioned')->get();
        $this->assertSame([self::HANA], $rows->pluck('user_id')->map(intval(...))->all());
        $this->assertEquals([self::MARCO], $rows->pluck('from_user_id')->all());
    }

    #[Test]
    public function posting_follows_the_discussion_when_the_author_wants_that(): void
    {
        $prefer = fn (string $preference) => $this->database()->table('users')->where('id', self::HANA)->update(['preferences' => json_encode([$preference => true])]);

        $prefer('followAfterReply');
        $this->reply(self::HANA, true);

        $prefer('followAfterCreate');
        $id = (int) $this->start(self::HANA)['id'];

        $this->assertEquals(2, $this->database()->table('discussion_user')->where('user_id', self::HANA)->where('subscription', 'follow')->count());
        $this->assertSame('follow', $this->api('GET', "/api/discussions/$id", self::HANA)['data']['attributes']['subscription']);
    }

    #[Test]
    public function a_page_of_anonymous_posts_takes_no_query_per_post(): void
    {
        $count = function (int $actor): int {
            (fn () => $this->rows = [])->call($this->app()->getContainer()->make(AnonymousLabels::class));

            $db = $this->database();
            $db->flushQueryLog();
            $db->enableQueryLog();
            $this->api('GET', '/api/posts?filter[discussion]=1', $actor);

            return count(array_filter($db->getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'anonymous_')));
        };

        $id = (int) $this->reply(self::HANA, true)['id'];
        $this->reply(self::HANA, true, 1, "@\"x\"#p$id");
        $few = $count(self::HANA);

        foreach (range(1, 6) as $i) {
            $id = (int) $this->reply($i % 2 ? self::HANA : self::MARCO, true, 1, "@\"x\"#p$id")['id'];
        }

        $this->assertSame($few, $count(self::HANA));
    }
}
