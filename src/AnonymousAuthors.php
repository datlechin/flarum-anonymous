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

class AnonymousAuthors
{
    /** @var WeakMap<Post|Discussion, true> */
    private WeakMap $requested;

    /** @var WeakMap<Post, array{user_id: int, ip_address: ?string}> */
    private WeakMap $pending;

    public function __construct(private readonly ConnectionInterface $db)
    {
        $this->requested = new WeakMap();
        $this->pending = new WeakMap();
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

        if (! $model instanceof CommentPost || ! $model->user_id || ! ($this->isRequested($model) || $this->opensAnonymousDiscussion($model))) {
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
    }

    // Anything that later fills in who did it must not name the author.
    public function protect(Post|Discussion $model): void
    {
        $columns = array_filter(
            $model instanceof Discussion ? ['hidden_user_id'] : ['user_id', 'edited_user_id', 'hidden_user_id'],
            fn (string $column): bool => $model->isDirty($column) && $model->getAttribute($column) !== null,
        );

        $isComment = $model instanceof CommentPost;

        if ($isComment && $model->exists && $model->isDirty(['ip_address', 'created_via', 'created_via_name']) && $this->isAnonymous($model)) {
            $this->stripOrigin($model);
        }

        if (! $columns || ($isComment && ! $model->exists)) {
            return;
        }

        $author = $isComment
            ? $this->authorOf($model)
            : $this->authorOfDiscussion($model instanceof Discussion ? $model : $model->discussion);

        foreach ($author ? $columns : [] as $column) {
            if ((int) $model->getAttribute($column) === $author) {
                $model->setAttribute($column, null);
            }
        }
    }

    public function isAnonymous(Post $post): bool
    {
        return $this->db->table('anonymous_posts')->where('post_id', $post->id)->exists();
    }

    public function isAuthor(Post|Discussion $model, User $user): bool
    {
        return $user->exists && $user->id === ($model instanceof Discussion ? $this->authorOfDiscussion($model) : $this->authorOf($model));
    }

    public function numberOf(?Post $post): ?int
    {
        return $post ? $this->db->table('anonymous_posts')->where('post_id', $post->id)->value('number') : null;
    }

    public function authorOf(Post $post): ?int
    {
        return $this->db->table('anonymous_authors')->where('post_id', $post->id)->value('user_id');
    }

    public function authorOfDiscussion(?Discussion $discussion): ?int
    {
        return $discussion?->first_post_id
            ? $this->db->table('anonymous_authors')->where('post_id', $discussion->first_post_id)->value('user_id')
            : null;
    }

    // Core creates the first post through an inner request that drops the field,
    // then copies that post's author back to the discussion.
    private function opensAnonymousDiscussion(Post $post): bool
    {
        $discussion = $post->discussion;

        return $discussion !== null && $discussion->user_id === null && $discussion->first_post_id === null;
    }

    private function stripOrigin(Post $post): void
    {
        $post->ip_address = null;
        $post->created_via = null;
        $post->created_via_name = null;
    }

    private function inDiscussion(int $id): Builder
    {
        return $this->db->table('anonymous_posts')
            ->join('posts', 'posts.id', '=', 'anonymous_posts.post_id')
            ->leftJoin('anonymous_authors', 'anonymous_authors.post_id', '=', 'anonymous_posts.post_id')
            ->where('posts.discussion_id', $id);
    }
}
