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
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Group\PermissionCache;
use Flarum\Post\Post;
use Flarum\Testing\integration\ConsoleTestCase;
use Flarum\Testing\integration\RetrievesAuthorizedUsers;
use Flarum\User\User;

abstract class AnonymousTestCase extends ConsoleTestCase
{
    use RetrievesAuthorizedUsers;

    protected const ADMIN = 1;
    protected const HANA = 2;
    protected const MARCO = 3;
    protected const MODERATOR = 4;

    /** @var string[] */
    protected array $with = ['flarum-tags', 'flarum-flags', 'flarum-approval', 'flarum-mentions', 'flarum-likes', 'flarum-subscriptions'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->extend((new Extend\ServiceProvider())->register(RecordingQueueProvider::class));
        $this->extension(...[...$this->with, 'datlechin-anonymous']);

        $now = Carbon::parse('2026-12-01');
        $user = fn (int $id, string $name): array => ['id' => $id, 'username' => $name, 'email' => "$name@machine.local", 'is_email_confirmed' => 1, 'joined_at' => $now];

        $this->prepareDatabase([
            User::class => [
                $user(self::HANA, 'secretivehana'),
                $user(self::MARCO, 'marco'),
                $user(self::MODERATOR, 'olivia'),
            ],
            'group_user' => [
                ['user_id' => self::MODERATOR, 'group_id' => 4],
            ],
            Discussion::class => [
                ['id' => 1, 'title' => 'Help', 'created_at' => $now, 'last_posted_at' => $now, 'user_id' => self::MARCO, 'first_post_id' => 1, 'comment_count' => 1, 'participant_count' => 1],
            ],
            Post::class => [
                ['id' => 1, 'number' => 1, 'discussion_id' => 1, 'created_at' => $now, 'user_id' => self::MARCO, 'type' => 'comment', 'content' => '<t><p>Hi</p></t>'],
            ],
            'group_permission' => array_map(fn (string $permission): array => ['permission' => $permission, 'group_id' => 3], $this->memberPermissions()),
        ]);

        $this->setting('allow_renaming', '-1');
        $this->setting('allow_post_editing', '-1');
        $this->setting('allow_hide_own_posts', '-1');
        $this->setting('flarum-tags.min_primary_tags', 0);
        $this->setting('flarum-tags.min_secondary_tags', 0);
    }

    /** @var int[] */
    protected array $defaultTags = [];

    /** @return string[] */
    protected function memberPermissions(): array
    {
        return [
            'postWithoutThrottle',
            'discussion.startAnonymously',
            'discussion.replyAnonymously',
            ...(in_array('flarum-approval', $this->with) ? ['discussion.startWithoutApproval', 'discussion.replyWithoutApproval'] : []),
        ];
    }

    /** @return array<string, mixed> */
    protected function api(string $method, string $path, int $actor, array $data = [], int $status = 200): array
    {
        $request = $this->request($method, $path, ($actor ? ['authenticatedAs' => $actor] : []) + ($data ? ['json' => ['data' => $data]] : []));
        parse_str($request->getUri()->getQuery(), $query);

        $response = $this->send($request->withQueryParams($query));
        $body = (string) $response->getBody();

        $this->assertEquals($status, $response->getStatusCode(), $body);

        return json_decode($body, true) ?? [];
    }

    /** @return array<string, mixed> */
    protected function reply(int $actor, bool $anonymous, int $discussion = 1, string $content = 'A reply', int $status = 201): array
    {
        return $this->api('POST', '/api/posts', $actor, [
            'type' => 'posts',
            'attributes' => ['content' => $content] + ($anonymous ? ['isAnonymous' => true] : []),
            'relationships' => ['discussion' => ['data' => ['type' => 'discussions', 'id' => (string) $discussion]]],
        ], $status)['data'] ?? [];
    }

    /**
     * @param int[]|null $tags
     * @return array<string, mixed>
     */
    protected function start(int $actor, bool $anonymous = true, ?array $tags = null, int $status = 201): array
    {
        return $this->api('POST', '/api/discussions', $actor, [
            'type' => 'discussions',
            'attributes' => ['title' => 'A secret', 'content' => 'Something'] + ($anonymous ? ['isAnonymous' => true] : []),
        ] + (in_array('flarum-tags', $this->with) ? ['relationships' => ['tags' => ['data' => array_map(fn (int $id): array => ['type' => 'tags', 'id' => (string) $id], $tags ?? $this->defaultTags)]]] : []), $status)['data'] ?? [];
    }

    /** @return array<string, mixed> */
    protected function patch(string $type, int|string $id, int $actor, array $attributes, int $status = 200): array
    {
        return $this->api('PATCH', "/api/$type/$id", $actor, ['type' => $type, 'id' => (string) $id, 'attributes' => $attributes], $status)['data'] ?? [];
    }

    protected function withoutPermission(string $permission): void
    {
        $this->database()->table('group_permission')->where('permission', $permission)->delete();
        $this->app()->getContainer()->make(PermissionCache::class)->flush();
    }

    protected function queue(): RecordingQueue
    {
        return $this->app()->getContainer()->make('flarum.queue.connection')->getDriver();
    }

    protected function row(string $table, int|string $id): ?object
    {
        return $this->database()->table($table)->find($id);
    }
}
