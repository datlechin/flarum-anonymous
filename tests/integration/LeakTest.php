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

use Flarum\Api\JsonApi;
use Flarum\Audit\AuditLogger;
use Flarum\Realtime\Push\Jobs\SendOwnStateJob;
use Flarum\Tags\Tag;
use Flarum\User\User;
use Laminas\Diactoros\ServerRequest;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use Pusher\Pusher;
use Tobyz\JsonApiServer\Resource\Resource;
use Tobyz\JsonApiServer\Schema\Field\Relationship;

// Nothing but the tables listed here may tell who wrote an anonymous post, whoever asks.
class LeakTest extends AnonymousTestCase
{
    private const AUTHOR = 987654;
    private const MARKERS = ['987654', 'zebrafinch', '203.0.113.77'];

    // The id of a row in the database is enough to name its owner, so these are for those who can read it.
    private const KNOWN_ROWS = [
        'access_tokens' => 'sessions, with the address they come from',
        'anonymous_authors' => 'who wrote what',
        'anonymous_blocks' => 'who is blocked',
        'discussion_user' => 'what the author has read and follows',
        'notifications' => 'what the author is told about',
        'unsubscribe_tokens' => 'links in mail to the author',
        'users' => 'when the author was last seen',
    ];

    protected array $with = [
        'flarum-tags', 'flarum-flags', 'flarum-approval', 'flarum-mentions', 'flarum-likes', 'flarum-subscriptions', 'flarum-lock',
        'flarum-sticky', 'flarum-suspend', 'flarum-audit', 'flarum-gdpr', 'flarum-realtime', 'fof-upload', 'fof-polls', 'fof-drafts',
        'fof-reactions', 'fof-gamification', 'fof-webhooks',
    ];

    protected array $defaultTags = [1];

    protected function setUp(): void
    {
        parent::setUp();

        AuditLogger::$testMode = true;
        $this->config('debug', false);

        $mail = array_fill_keys(['notify_postMentioned_email', 'notify_userMentioned_email', 'notify_newPost_email', 'notify_postLiked_email'], true);

        $this->prepareDatabase([
            User::class => [
                ['id' => self::AUTHOR, 'username' => 'zebrafinch', 'email' => 'zebrafinch@machine.local', 'is_email_confirmed' => 1, 'joined_at' => '2026-12-01', 'preferences' => json_encode($mail)],
                ['id' => 5, 'username' => 'priya', 'email' => 'priya@machine.local', 'is_email_confirmed' => 1, 'joined_at' => '2026-12-01', 'preferences' => json_encode($mail)],
            ],
            Tag::class => [
                ['id' => 1, 'name' => 'Talk', 'slug' => 'talk', 'position' => 0],
            ],
            'discussion_user' => [
                ['user_id' => 5, 'discussion_id' => 1, 'subscription' => 'follow', 'last_read_post_number' => 1],
            ],
            'webhooks' => [
                ['id' => 1, 'service' => 'discord', 'url' => 'https://127.0.0.1:9/hook', 'events' => json_encode([
                    'Flarum\\Discussion\\Event\\Started', 'Flarum\\Discussion\\Event\\Renamed', 'Flarum\\Post\\Event\\Posted', 'Flarum\\Post\\Event\\Revised', 'Flarum\\Post\\Event\\Hidden', 'Flarum\\Post\\Event\\Restored', 'Flarum\\Post\\Event\\Deleted',
                ]), 'group_id' => 1],
            ],
        ]);
    }

    protected function tearDown(): void
    {
        AuditLogger::$testMode = false;

        parent::tearDown();
    }

    // Every response is checked as a whole here, on purpose not for its queries.
    protected function detectsRepeatedQueries(): bool
    {
        return false;
    }

    protected function memberPermissions(): array
    {
        return [...parent::memberPermissions(), 'searchUsers', 'user.viewLastSeenAt', 'discussion.polls.start', 'discussion.polls.vote', 'discussion.hidePosts', 'user.saveDrafts'];
    }

    protected function request(string $method, string $path, array $options = []): ServerRequestInterface
    {
        $request = parent::request($method, $path, $options);

        if (($options['authenticatedAs'] ?? null) !== self::AUTHOR) {
            return $request;
        }

        $from = new ServerRequest(['REMOTE_ADDR' => '203.0.113.77'], [], $request->getUri(), $method, $request->getBody(), $request->getHeaders(), $request->getCookieParams(), $request->getQueryParams(), $request->getParsedBody());

        foreach ($request->getAttributes() as $name => $value) {
            $from = $from->withAttribute($name, $value);
        }

        return $from;
    }

    #[Test]
    public function nothing_tells_who_wrote_an_anonymous_post(): void
    {
        $container = $this->app()->getContainer();
        $container->instance(Pusher::class, $pusher = new RecordingPusher([self::ADMIN, self::MARCO, self::MODERATOR, 5]));
        $container->instance('symfony.mailer.transport', $mail = new RecordingTransport());

        // A member like any other, with a name in every list of them.
        $named = (int) $this->reply(self::MARCO, false, 1, 'By name')['id'];
        $this->queue()->payloads = [];

        $answers = $this->answers([1, $named], [1]);
        $rows = $this->rows();
        $profile = $this->profile();

        $discussion = (int) $this->start(self::AUTHOR)['id'];
        $first = (int) $this->row('discussions', $discussion)->first_post_id;
        $reply = (int) $this->reply(self::AUTHOR, true, 1, "@\"marco\"#p$named and @\"priya\"#5")['id'];
        $hidden = (int) $this->reply(self::AUTHOR, true, $discussion)['id'];
        $deleted = (int) $this->reply(self::AUTHOR, true, $discussion)['id'];
        $this->reply(self::MARCO, false, 1, "@\"x\"#p$reply back");
        $this->check($rows, 'writing');

        $this->patch('posts', $reply, self::AUTHOR, ['content' => "@\"marco\"#p$named edited"]);
        $this->check($rows, 'editing');

        $this->patch('posts', $reply, self::AUTHOR, ['isHidden' => true]);
        $this->patch('posts', $reply, self::ADMIN, ['isHidden' => false]);
        $this->patch('posts', $hidden, self::AUTHOR, ['isHidden' => true]);
        $this->check($rows, 'hiding and restoring');

        $this->patch('discussions', $discussion, self::AUTHOR, ['title' => 'Still a secret']);
        $this->check($rows, 'renaming');

        $this->withoutPermission('discussion.replyWithoutApproval');
        $pending = (int) $this->reply(self::AUTHOR, true)['id'];
        $approved = (int) $this->reply(self::AUTHOR, true)['id'];
        $this->patch('posts', $approved, self::MODERATOR, ['isApproved' => true]);
        $this->check($rows, 'approving');

        $asked = $this->patch('posts', $reply, self::MARCO, ['isLiked' => true]);
        $this->assertStringNotContainsString('zebrafinch', json_encode($asked));
        $this->api('POST', '/api/flags', self::MARCO, ['type' => 'flags', 'attributes' => ['reason' => 'spam'], 'relationships' => ['post' => ['data' => ['type' => 'posts', 'id' => (string) $reply]]]], 201);
        $this->check($rows, 'liking and flagging');

        $this->api('POST', '/api/anonymous-blocks', self::MODERATOR, ['type' => 'anonymous-blocks', 'relationships' => ['post' => ['data' => ['type' => 'posts', 'id' => (string) $reply]]]], 201);
        $this->api('POST', '/api/anonymous-reveals', self::ADMIN, ['type' => 'anonymous-reveals', 'attributes' => ['reason' => 'Report 41'], 'relationships' => ['post' => ['data' => ['type' => 'posts', 'id' => (string) $reply]]]], 201);
        $this->check($rows, 'moderating');

        $this->api('DELETE', "/api/posts/$deleted", self::ADMIN, [], 204);
        $this->check($rows, 'deleting');

        $after = $this->answers([1, $named, $first, $reply, $hidden, $pending, $approved], [1, $discussion]);

        foreach ($after as $request => $count) {
            $this->assertLessThanOrEqual($answers[$request] ?? 0, $count, "$request names the author");
        }

        $this->assertSame($profile, $this->profile());

        $this->assertNotEmpty($pusher->pushed);

        foreach ($pusher->pushed as $push) {
            $this->assertSame(0, $this->markers($push['body']), "Realtime to {$push['to']}: {$push['body']}");
        }

        $this->assertContains('priya@machine.local', array_column($mail->sent, 'to'));

        foreach ($mail->sent as $message) {
            if ($message['to'] !== 'zebrafinch@machine.local') {
                $this->assertSame(0, $this->markers($message['body']), "Mail to {$message['to']}: {$message['body']}");
            }
        }

    }

    // What others see on the author's profile, where a count going up would tell. When they were last seen does too, and isn't hidden.
    private function profile(): array
    {
        $user = $this->api('GET', '/api/users/'.self::AUTHOR, self::MODERATOR);
        unset($user['data']['attributes']['lastSeenAt']);

        return [
            $user,
            $this->api('GET', '/api/posts?filter[author]=zebrafinch', self::MODERATOR),
            $this->api('GET', '/api/discussions?filter[author]=zebrafinch', self::MODERATOR),
        ];
    }

    // One count of the markers per request. Only more of them than before says something about a post.
    private function answers(array $posts, array $discussions): array
    {
        $counts = [];

        foreach ($this->paths($posts, $discussions) as $path) {
            foreach (['guest' => 0, 'member' => self::MARCO, 'moderator' => self::MODERATOR, 'admin' => self::ADMIN] as $who => $actor) {
                $request = $this->request('GET', $path, $actor ? ['authenticatedAs' => $actor] : []);
                parse_str($request->getUri()->getQuery(), $query);
                $response = $this->send($request->withQueryParams($query));
                $status = $response->getStatusCode();

                $this->assertLessThan(500, $status, "$path as $who");
                $this->assertNotSame(400, $status, "$path as $who: ".$response->getBody());

                if ($status < 300) {
                    $counts["$path as $who"] = $this->markers((string) $response->getBody());
                }
            }
        }

        return $counts;
    }

    /** @return string[] */
    private function paths(array $posts, array $discussions): array
    {
        $container = $this->app()->getContainer();
        $api = $container->make(JsonApi::class);
        $paths = [];

        foreach (['api' => 'flarum.api.routes', 'forum' => 'flarum.forum.routes', 'admin' => 'flarum.admin.routes'] as $frontend => $routes) {
            foreach ($container->make($routes)->getRoutes() as $name => $route) {
                // Announcements come from another server, and the other one only counts seconds.
                if ($route['method'] !== 'GET' || in_array($name, ['announcements.list', 'streaming.check'])) {
                    continue;
                }

                $type = explode('/', $route['path'])[1];
                $ids = match ($type) {
                    'posts' => $posts,
                    'discussions', 'd' => $discussions,
                    'users' => [self::MARCO],
                    'u' => ['marco'],
                    't' => ['talk'],
                    default => [1],
                };
                $include = $frontend === 'api' && isset($api->resources[$type]) ? $this->includes($api, $api->resources[$type]) : [];

                foreach (str_contains($route['path'], '{') ? $ids : [1] as $id) {
                    $path = str_replace(['[', ']'], '', preg_replace('/\{(?:[^{}]|\{[^{}]*\})*\}/', (string) $id, $route['path'], 1));
                    $path = ($frontend === 'forum' ? '' : "/$frontend").preg_replace('/\/?\{(?:[^{}]|\{[^{}]*\})*\}/', '', $path);
                    $paths[] = $path;

                    if ($include) {
                        $paths[] = $path.'?include='.implode(',', $include);
                    }
                }
            }
        }

        foreach (['secret', 'zebra'] as $typed) {
            $paths[] = "/api/discussions?filter[q]=$typed&include=mostRelevantPost";
            $paths[] = "/api/posts?filter[q]=$typed";
        }

        return array_values(array_unique($paths));
    }

    /** @return string[] */
    private function includes(JsonApi $api, Resource $resource, int $depth = 2): array
    {
        $paths = [];

        foreach ($resource->resolveFields() as $field) {
            if (! $field instanceof Relationship || ! $field->includable) {
                continue;
            }

            $paths[] = $field->name;

            foreach ($depth > 1 ? $field->collections : [] as $type) {
                foreach (isset($api->resources[$type]) ? $this->includes($api, $api->resources[$type], $depth - 1) : [] as $nested) {
                    $paths[] = "$field->name.$nested";
                }
            }
        }

        return $paths;
    }

    private function check(array $before, string $step): void
    {
        foreach ($this->queue()->payloads as $payload) {
            $job = json_decode($payload, true)['displayName'];

            // To the author's own channel: what they have read.
            if ($job !== SendOwnStateJob::class) {
                $this->assertSame(0, $this->markers($payload), "$job after $step");
            }
        }

        $this->queue()->runAll($this->app()->getContainer());

        foreach ($this->rows() as $table => $rows) {
            if (! isset(self::KNOWN_ROWS[$table])) {
                $this->assertSame([], array_values(array_diff($rows, $before[$table] ?? [])), "$table names the author after $step");
            }
        }
    }

    /** @return array<string, string[]> */
    private function rows(): array
    {
        $tables = $this->database()->getSchemaBuilder()->getTableListing($this->database()->getDriverName() === 'sqlite' ? null : $this->database()->getSchemaBuilder()->getCurrentSchemaName(), false);
        $prefix = $this->database()->getTablePrefix();
        $found = [];

        foreach ($tables as $table) {
            $table = $prefix && str_starts_with($table, $prefix) ? substr($table, strlen($prefix)) : $table;

            foreach ($this->database()->table($table)->get() as $row) {
                $row = json_encode(array_map(fn (mixed $value) => is_resource($value) ? stream_get_contents($value) : $value, (array) $row), JSON_INVALID_UTF8_SUBSTITUTE);

                if ($this->markers($row)) {
                    $found[$table][] = $row;
                }
            }
        }

        return $found;
    }

    private function markers(string $text): int
    {
        return array_sum(array_map(fn (string $marker): int => substr_count($text, $marker), self::MARKERS));
    }
}
