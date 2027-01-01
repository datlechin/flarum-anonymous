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

use Datlechin\Anonymous\Gdpr\AnonymousPosts;
use Flarum\Audit\AuditLogger;
use Flarum\Gdpr\Testing\InteractsWithGdpr;
use PHPUnit\Framework\Attributes\Test;

class ModerationTest extends AnonymousTestCase
{
    use InteractsWithGdpr;

    protected array $with = ['flarum-audit', 'flarum-gdpr'];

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

    /** @return array<string, mixed> */
    private function reveal(int $actor, int $post, ?string $reason = 'Threats in the post', int $status = 201): array
    {
        return $this->api('POST', '/api/anonymous-reveals', $actor, [
            'type' => 'anonymous-reveals',
            'attributes' => $reason === null ? [] : ['reason' => $reason],
            'relationships' => ['post' => ['data' => ['type' => 'posts', 'id' => (string) $post]]],
        ], $status)['data'] ?? [];
    }

    /** @return array<string, mixed> */
    private function block(int $actor, int $post, int $status = 201): array
    {
        return $this->api('POST', '/api/anonymous-blocks', $actor, [
            'type' => 'anonymous-blocks',
            'relationships' => ['post' => ['data' => ['type' => 'posts', 'id' => (string) $post]]],
        ], $status);
    }

    #[Test]
    public function an_admin_reveals_with_a_reason_and_it_is_logged_without_the_name(): void
    {
        $post = (int) $this->reply(self::HANA, true)['id'];

        $this->reveal(self::ADMIN, $post, null, 422);
        $this->reveal(self::ADMIN, $post, '', 422);

        $attributes = $this->reveal(self::ADMIN, $post)['attributes'];
        $this->assertSame('secretivehana', $attributes['author']['username']);
        $this->assertSame('127.0.0.1', $attributes['ipAddress']);

        $row = $this->database()->table('anonymous_reveals')->first();
        $this->assertEquals([$post, self::ADMIN, 'Threats in the post'], [$row->post_id, $row->actor_id, $row->reason]);

        $log = $this->database()->table('audit_log')->where('action', 'anonymous.revealed')->first();
        $this->assertEquals(self::ADMIN, $log->actor_id);
        $this->assertEquals(['discussion_id' => 1, 'post_id' => $post, 'reason' => 'Threats in the post'], json_decode($log->payload, true));

        $list = $this->api('GET', '/api/anonymous-reveals', self::ADMIN);
        $this->assertCount(1, $list['data']);
        $this->assertStringNotContainsString('secretivehana', json_encode($list));
        $this->assertArrayNotHasKey('author', $list['data'][0]['attributes']);
        $this->assertArrayNotHasKey('ipAddress', $list['data'][0]['attributes']);
    }

    #[Test]
    public function others_cannot_reveal(): void
    {
        $post = (int) $this->reply(self::HANA, true)['id'];

        $this->reveal(self::MODERATOR, $post, 'Curious', 403);
        $this->reveal(self::HANA, $post, 'Curious', 403);
        $this->api('GET', '/api/anonymous-reveals', self::MODERATOR, [], 403);
        $this->reveal(self::ADMIN, 1, 'Not anonymous', 403);

        $this->assertEquals(0, $this->database()->table('anonymous_reveals')->count());
    }

    #[Test]
    public function revealing_your_own_post_does_not_hide_you_from_the_log(): void
    {
        $post = (int) $this->reply(self::ADMIN, true)['id'];
        $this->reveal(self::ADMIN, $post);

        $this->assertEquals(self::ADMIN, $this->database()->table('audit_log')->where('action', 'anonymous.revealed')->value('actor_id'));
    }

    #[Test]
    public function a_moderator_blocks_someone_without_learning_who(): void
    {
        $post = (int) $this->reply(self::HANA, true)['id'];
        $other = (int) $this->start(self::HANA)['id'];

        $this->block(self::MARCO, $post, 403);

        $response = $this->block(self::MODERATOR, $post);
        $this->assertStringNotContainsString('secretivehana', json_encode($response));
        $this->assertSame((int) $response['data']['id'], $this->api('GET', "/api/posts/$post", self::MODERATOR)['data']['attributes']['anonymousBlockId']);

        $this->reply(self::HANA, true, 1, 'x', 403);
        $this->reply(self::HANA, true, $other, 'x', 403);
        $this->start(self::HANA, true, [], 403);
        $this->reply(self::HANA, false);
        $this->reply(self::MARCO, true);

        $this->assertArrayNotHasKey('anonymousBlockId', $this->api('GET', "/api/posts/$post", self::HANA)['data']['attributes']);

        $list = $this->api('GET', '/api/anonymous-blocks', self::MODERATOR);
        $this->assertCount(1, $list['data']);
        $this->assertStringNotContainsString('secretivehana', json_encode($list));

        $this->api('DELETE', '/api/anonymous-blocks/'.$response['data']['id'], self::MODERATOR, [], 204);
        $this->reply(self::HANA, true);

        $log = $this->database()->table('audit_log')->whereIn('action', ['anonymous.blocked', 'anonymous.unblocked'])->orderBy('id')->get();
        $this->assertSame(['anonymous.blocked', 'anonymous.unblocked'], $log->pluck('action')->all());
        $this->assertEquals([['discussion_id' => 1, 'post_id' => $post]], $log->map(fn (object $row): array => json_decode($row->payload, true))->unique()->all());
    }

    #[Test]
    public function blocking_does_not_tell_that_two_posts_share_an_author(): void
    {
        $first = (int) $this->reply(self::HANA, true)['id'];
        $discussion = (int) $this->start(self::HANA)['id'];
        $second = (int) $this->row('discussions', $discussion)->first_post_id;

        $this->block(self::MODERATOR, $first);

        $this->assertNull($this->api('GET', "/api/posts/$second", self::MODERATOR)['data']['attributes']['anonymousBlockId']);
        $this->block(self::MODERATOR, $second);
        $this->block(self::MODERATOR, $second);

        $this->assertEquals(2, $this->database()->table('anonymous_blocks')->count());
    }

    #[Test]
    public function anonymizing_also_cuts_the_link_through_a_block(): void
    {
        $post = (int) $this->reply(self::HANA, true)['id'];
        $this->block(self::MODERATOR, $post);

        $this->gdprDataType(AnonymousPosts::class, self::HANA)->anonymize();

        $row = $this->database()->table('anonymous_blocks')->first();
        $this->assertEquals(self::HANA, $row->user_id);
        $this->assertNull($row->post_id);

        $this->block(self::MODERATOR, $post, 422);
        $this->assertNull($this->reveal(self::ADMIN, $post)['attributes']['author']);
    }
}
