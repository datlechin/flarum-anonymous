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
use Datlechin\Anonymous\Gdpr\AnonymousPosts;
use Flarum\Audit\AuditLogger;
use Flarum\Gdpr\Events\Exporting;
use Flarum\Gdpr\Testing\InteractsWithGdpr;
use Flarum\User\User;
use FoF\Drafts\Draft;
use FoF\Polls\Poll;
use FoF\Upload\File;
use Illuminate\Contracts\Events\Dispatcher;
use PHPUnit\Framework\Attributes\Test;

class AdaptersTest extends AnonymousTestCase
{
    use InteractsWithGdpr;

    protected array $with = ['flarum-flags', 'flarum-approval', 'flarum-lock', 'flarum-sticky', 'flarum-gdpr', 'flarum-audit', 'fof-upload', 'fof-polls', 'fof-drafts'];

    protected function setUp(): void
    {
        parent::setUp();

        AuditLogger::$testMode = true;
    }

    protected function tearDown(): void
    {
        AuditLogger::$testMode = false;

        parent::tearDown();
    }

    protected function memberPermissions(): array
    {
        return [...parent::memberPermissions(), 'discussion.polls.start', 'discussion.polls.vote', 'polls.selfEdit', 'user.saveDrafts', 'user.scheduleDrafts'];
    }

    #[Test]
    public function the_audit_log_does_not_name_the_author(): void
    {
        $id = (int) $this->start(self::HANA)['id'];
        $post = (int) $this->reply(self::HANA, true)['id'];
        $this->patch('posts', $post, self::HANA, ['content' => 'Changed']);
        $this->patch('posts', $post, self::HANA, ['isHidden' => true]);
        $this->patch('discussions', $id, self::HANA, ['title' => 'Renamed']);
        $this->reply(self::HANA, false);

        $rows = $this->database()->table('audit_log')->where('action', '!=', 'extension.enabled')->orderBy('id')->get();
        $this->assertSame(['discussion.created', 'post.created', 'post.revised', 'post.hidden', 'discussion.renamed', 'post.created'], $rows->pluck('action')->all());

        $named = $rows->pop();
        $this->assertEquals(self::HANA, $named->actor_id);
        $this->assertNotNull($named->ip_address);

        foreach ($rows as $row) {
            $this->assertNull($row->actor_id);
            $this->assertNull($row->ip_address);
            $this->assertNull($row->ip_hex);
            $this->assertTrue(json_decode($row->payload, true)['anonymous']);
        }
    }

    #[Test]
    public function what_only_a_moderator_can_do_keeps_their_name(): void
    {
        $id = (int) $this->start(self::MODERATOR)['id'];
        $this->patch('discussions', $id, self::MODERATOR, ['isLocked' => true]);
        $this->patch('discussions', $id, self::MODERATOR, ['isSticky' => true]);

        $this->assertEquals([self::MODERATOR, self::MODERATOR], $this->database()->table('posts')->where('discussion_id', $id)->where('type', '!=', 'comment')->pluck('user_id')->all());
        $this->assertEquals([self::MODERATOR, self::MODERATOR], $this->database()->table('audit_log')->whereIn('action', ['discussion.locked', 'discussion.stickied'])->pluck('actor_id')->all());
    }

    #[Test]
    public function files_are_no_longer_the_authors(): void
    {
        $this->app();

        $file = function (string $name): File {
            return File::query()->findOrFail($this->database()->table('fof_upload_files')->insertGetId([
                'actor_id' => self::HANA, 'base_name' => $name, 'path' => $name, 'url' => "https://127.0.0.1:9/$name", 'type' => 'image/png',
                'size' => 1, 'upload_method' => 'local', 'tag' => 'file', 'uuid' => "0000-$name", 'created_at' => Carbon::now(),
            ]));
        };

        [$posted, $added, $named] = [$file('a.png'), $file('b.png'), $file('c.png')];

        $post = (int) $this->reply(self::HANA, true, 1, "Look: $posted->url")['id'];
        $this->reply(self::HANA, false, 1, "By name: $named->url");

        $this->assertNull($posted->fresh()->actor_id);
        $this->assertSame(self::HANA, $added->fresh()->actor_id);

        $this->patch('posts', $post, self::HANA, ['content' => "Look: $posted->url $added->url"]);

        $this->assertNull($added->fresh()->actor_id);
        $this->assertSame(self::HANA, $named->fresh()->actor_id);
    }

    #[Test]
    public function a_poll_is_not_the_authors(): void
    {
        $poll = ['question' => 'Really?', 'publicPoll' => true, 'allowMultipleVotes' => false, 'maxVotes' => 0, 'options' => [['answer' => 'Yes'], ['answer' => 'No']]];

        $post = fn (int $actor, bool $anonymous): array => $this->api('POST', '/api/posts', $actor, [
            'type' => 'posts',
            'attributes' => ['content' => 'Vote', 'poll' => $poll, 'isAnonymous' => $anonymous],
            'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => '1']]],
        ], 201);

        $post(self::HANA, true);
        $post(self::HANA, false);

        $this->assertSame([null, self::HANA], Poll::query()->orderBy('id')->pluck('user_id')->map(fn ($id) => $id === null ? null : (int) $id)->all());

        $logged = $this->database()->table('audit_log')->where('action', 'poll.created')->orderBy('id')->pluck('actor_id')->all();
        $this->assertEquals([null, self::HANA], $logged);
    }

    #[Test]
    public function a_scheduled_draft_is_posted_anonymously_or_not_at_all(): void
    {
        $this->setting('fof-drafts.enable_scheduled_drafts', '1');
        $this->app();

        $draft = function (string $content): int {
            $draft = (new Draft())->forceFill([
                'user_id' => self::HANA, 'title' => '', 'content' => $content, 'extra' => ['isAnonymous' => true],
                'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => '1']]],
                'scheduled_for' => Carbon::now()->subMinute(), 'scheduled_validation_error' => '', 'updated_at' => Carbon::now(), 'ip_address' => '203.0.113.7',
            ]);
            $draft->save();

            return $draft->id;
        };

        $draft('From a draft');
        $this->runCommand(['command' => 'drafts:publish']);

        $post = $this->database()->table('posts')->where('discussion_id', 1)->where('number', 2)->first();
        $this->assertNotNull($post);
        $this->assertNull($post->user_id);
        $this->assertNull($post->ip_address);

        $this->withoutPermission('discussion.replyAnonymously');
        $id = $draft('Too late');
        $this->runCommand(['command' => 'drafts:publish']);

        $this->assertSame(2, (int) $this->database()->table('posts')->count());
        $this->assertNotEmpty($this->row('drafts', $id)->scheduled_validation_error);
    }

    #[Test]
    public function an_export_has_anonymous_posts_only_for_whoever_may_see_them(): void
    {
        $id = (int) $this->reply(self::HANA, true)['id'];

        $export = function (int $actor): array {
            $this->app()->getContainer()->make(Dispatcher::class)->dispatch(new Exporting(User::findOrFail(self::HANA), User::findOrFail($actor)));

            return $this->gdprDataType(AnonymousPosts::class, self::HANA)->export();
        };

        $own = $export(self::HANA);
        $this->assertArrayHasKey("anonymous-posts/post-$id.json", $own[0]);
        $this->assertStringContainsString('127.0.0.1', $own[0]["anonymous-posts/post-$id.json"]);
        $this->assertEquals($own, $export(self::ADMIN));
        $this->assertSame(['anonymous-posts/README.txt'], array_keys($export(self::MODERATOR)));
    }

    #[Test]
    public function erasing_by_anonymizing_cuts_the_link(): void
    {
        $id = (int) $this->reply(self::HANA, true)['id'];

        $this->gdprDataType(AnonymousPosts::class, self::HANA)->anonymize();

        $row = $this->database()->table('anonymous_authors')->where('post_id', $id)->first();
        $this->assertNull($row->user_id);
        $this->assertNull($row->ip_address);
        $this->assertSame(1, $this->api('GET', "/api/posts/$id", self::MARCO)['data']['attributes']['anonymousNumber']);
    }

    #[Test]
    public function erasing_by_deleting_deletes_the_posts(): void
    {
        $this->reply(self::HANA, true);
        $this->start(self::HANA);

        $this->gdprDataType(AnonymousPosts::class, self::HANA)->delete();

        $this->assertEquals([1], $this->database()->table('posts')->pluck('id')->all());
        $this->assertEquals(1, $this->row('discussions', 1)->comment_count);
        $this->assertEquals(1, $this->row('discussions', 1)->last_post_id);
    }

    #[Test]
    public function ip_addresses_go_after_90_days(): void
    {
        $old = (int) $this->reply(self::HANA, true)['id'];
        $new = (int) $this->reply(self::HANA, true)['id'];
        $this->database()->table('anonymous_authors')->where('post_id', $old)->update(['created_at' => Carbon::now()->subDays(91)]);

        $this->runCommand(['command' => 'anonymous:clear-ips']);

        $ips = $this->database()->table('anonymous_authors')->pluck('ip_address', 'post_id');
        $this->assertNull($ips[$old]);
        $this->assertNotNull($ips[$new]);
        $this->assertStringContainsString('anonymous:clear-ips', $this->runCommand(['command' => 'schedule:list']));
    }
}
