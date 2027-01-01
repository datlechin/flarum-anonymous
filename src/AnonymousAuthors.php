<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous;

use Flarum\Discussion\Discussion;
use Flarum\Post\CommentPost;
use Flarum\Post\Post;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use WeakMap;

/** @phpstan-type OwnPost array{number: int, discussion_id: int, hid_post: bool, hid_discussion: bool} */
class AnonymousAuthors
{
    /** What only a moderator can do keeps their name: an anonymous label there would give them away as one. */
    private const MODERATION_POSTS = ['discussionLocked', 'discussionStickied', 'discussionTagged'];

    /** @var WeakMap<Post|Discussion, true> */
    private WeakMap $requested;

    /** @var WeakMap<Post, array{user_id: int, ip_address: ?string}> */
    private WeakMap $pending;

    /** @var WeakMap<User, array<int, OwnPost>> */
    private WeakMap $own;

    /** @var WeakMap<User, array<int>> */
    private WeakMap $joined;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly AnonymousLabels $labels
    ) {
        $this->requested = new WeakMap();
        $this->pending = new WeakMap();
        $this->forgetOwn();
    }

    public function request(Post|Discussion $model): void
    {
        $this->requested[$model] = true;
    }

    public function isRequested(Post|Discussion $model): bool
    {
        return isset($this->requested[$model]);
    }

    public function withhold(Post|Discussion $model): void
    {
        if ($model instanceof Discussion) {
            if ($this->isRequested($model)) {
                $model->user_id = null;
                $model->unsetRelation('user');
            }

            return;
        }

        if (! $model->user_id || ! $this->mustBeAnonymous($model)) {
            return;
        }

        $this->pending[$model] = ['user_id' => $model->user_id, 'ip_address' => $model->ip_address];

        $model->user_id = null;
        $model->unsetRelation('user');
        $this->stripOrigin($model);
    }

    public function record(Post $post): void
    {
        if (! $author = $this->pending[$post] ?? null) {
            return;
        }

        unset($this->pending[$post]);

        $this->db->transaction(function () use ($post, $author): void {
            $this->db->table('discussions')->where('id', $post->discussion_id)->lockForUpdate()->first(['id']);

            $number = $this->inDiscussion($post->discussion_id)->where('anonymous_authors.user_id', $author['user_id'])->value('anonymous_posts.number')
                ?? ($this->inDiscussion($post->discussion_id)->max('anonymous_posts.number') + 1);

            $this->db->table('anonymous_posts')->insert(['post_id' => $post->id, 'number' => $number]);
            $this->db->table('anonymous_authors')->insert(['post_id' => $post->id, 'created_at' => $post->created_at] + $author);
        });

        $this->labels->forget($post->id);
        $this->forgetOwn();
    }

    // Anything that later fills in who did it must not name the author.
    public function protect(Post|Discussion $model): void
    {
        if (! $model->exists) {
            return;
        }

        $isDiscussion = $model instanceof Discussion;
        $columns = $isDiscussion ? ['hidden_user_id'] : ['user_id', 'edited_user_id', 'hidden_user_id'];

        if (! $model->isDirty([...$columns, 'hidden_at', ...($isDiscussion ? [] : ['ip_address', 'created_via', 'created_via_name'])])) {
            return;
        }

        $row = $this->db->table('anonymous_authors')->where('post_id', $isDiscussion ? $model->first_post_id : $model->id)->first();

        if (! $row) {
            return;
        }

        $isAuthor = fn (string $column): bool => $row->user_id !== null && $model->getAttribute($column) !== null && (int) $model->getAttribute($column) === (int) $row->user_id;

        if ($model->isDirty('hidden_at')) {
            $this->db->table('anonymous_authors')->where('post_id', $row->post_id)->update([
                $isDiscussion ? 'hid_discussion' : 'hid_post' => $model->hidden_at !== null && $isAuthor('hidden_user_id'),
            ]);
            $this->forgetOwn();
        }

        foreach ($columns as $column) {
            if ($isAuthor($column)) {
                $model->setAttribute($column, null);
            }
        }

        if (! $isDiscussion) {
            $this->stripOrigin($model);
        }
    }

    public function isAnonymous(Post $post): bool
    {
        return $post->user_id === null && $this->labels->get($post->id) !== null;
    }

    public function isAuthor(Post|Discussion $model, User $user): bool
    {
        return $this->ownPost($model, $user) !== null;
    }

    /** @return OwnPost|null */
    public function ownPost(Post|Discussion $model, User $user): ?array
    {
        if ($model->user_id !== null || ! $user->exists) {
            return null;
        }

        if ($model instanceof Post) {
            return $this->ownPosts($user)[$model->id] ?? null;
        }

        $post = $this->ownPosts($user)[$model->first_post_id] ?? null;

        // Erasing a user's posts can leave a discussion opening with somebody else's.
        return $post && $post['number'] === 1 ? $post : null;
    }

    /** @return array<int, OwnPost> keyed by post ID */
    public function ownPosts(User $user): array
    {
        return $this->own[$user] ??= $this->db->table('anonymous_authors')
            ->join('posts', 'posts.id', '=', 'anonymous_authors.post_id')
            ->where('anonymous_authors.user_id', $user->id)
            ->get(['anonymous_authors.post_id', 'posts.number', 'posts.discussion_id', 'anonymous_authors.hid_post', 'anonymous_authors.hid_discussion'])
            ->mapWithKeys(fn (object $row): array => [(int) $row->post_id => [
                'number' => (int) $row->number,
                'discussion_id' => (int) $row->discussion_id,
                'hid_post' => (bool) $row->hid_post,
                'hid_discussion' => (bool) $row->hid_discussion,
            ]])
            ->all();
    }

    /** Whether somebody else replied anonymously: core's participant count leaves them out. */
    public function othersJoined(Discussion $discussion, User $starter): bool
    {
        $this->joined[$starter] ??= $this->db->table('anonymous_posts')
            ->join('posts', 'posts.id', '=', 'anonymous_posts.post_id')
            ->join('discussions', 'discussions.id', '=', 'posts.discussion_id')
            ->leftJoin('anonymous_authors', 'anonymous_authors.post_id', '=', 'anonymous_posts.post_id')
            ->where('posts.type', 'comment')
            ->where('posts.is_private', false)
            ->where(fn (Builder $query) => $query->whereNull('anonymous_authors.user_id')->orWhere('anonymous_authors.user_id', '!=', $starter->id))
            ->where(fn (Builder $query) => $query->where('discussions.user_id', $starter->id)
                ->orWhereIn('discussions.first_post_id', fn (Builder $query) => $query->select('post_id')->from('anonymous_authors')->where('user_id', $starter->id)))
            ->distinct()
            ->pluck('posts.discussion_id')
            ->map(intval(...))
            ->all();

        return in_array($discussion->id, $this->joined[$starter], true);
    }

    public function authorOf(Post $post): ?int
    {
        return $this->findAuthor($post->id);
    }

    public function ipOf(Post $post): ?string
    {
        return $this->db->table('anonymous_authors')->where('post_id', $post->id)->value('ip_address');
    }

    /** The author of a post, or of a discussion's first one. */
    public function findAuthor(?int $postId, ?int $discussionId = null): ?int
    {
        $id = $this->db->table('anonymous_authors')
            ->when(
                $postId,
                fn (Builder $query) => $query->where('post_id', $postId),
                fn (Builder $query) => $query->join('posts', 'posts.id', '=', 'anonymous_authors.post_id')->where('posts.discussion_id', $discussionId)->where('posts.number', 1)
            )
            ->value('anonymous_authors.user_id');

        return $id === null ? null : (int) $id;
    }

    public function forgetOwn(): void
    {
        $this->own = new WeakMap();
        $this->joined = new WeakMap();
    }

    private function mustBeAnonymous(Post $post): bool
    {
        if ($post instanceof CommentPost) {
            return $this->isRequested($post) || $this->opensAnonymousDiscussion($post);
        }

        if (in_array($post::$type, self::MODERATION_POSTS, true) || ! $post->discussion || $post->discussion->user_id !== null || ! $post->discussion->first_post_id) {
            return false;
        }

        return (int) $this->db->table('anonymous_authors')->where('post_id', $post->discussion->first_post_id)->value('user_id') === $post->user_id;
    }

    // Core creates the first post through an inner request that drops the field,
    // then copies that post's author back to the discussion.
    private function opensAnonymousDiscussion(CommentPost $post): bool
    {
        $discussion = $post->discussion;

        return $discussion !== null && $discussion->user_id === null && $discussion->first_post_id === null;
    }

    private function stripOrigin(Post $post): void
    {
        foreach (['ip_address', 'created_via', 'created_via_name'] as $column) {
            $post->setAttribute($column, null);
        }
    }

    private function inDiscussion(int $id): Builder
    {
        return $this->db->table('anonymous_posts')
            ->join('posts', 'posts.id', '=', 'anonymous_posts.post_id')
            ->leftJoin('anonymous_authors', 'anonymous_authors.post_id', '=', 'anonymous_posts.post_id')
            ->where('posts.discussion_id', $id);
    }
}
