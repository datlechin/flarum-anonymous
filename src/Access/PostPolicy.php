<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Access;

use Datlechin\Anonymous\AnonymousAuthors;
use Flarum\Post\Access\PostPolicy as CorePostPolicy;
use Flarum\Post\Post;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

class PostPolicy extends AbstractPolicy
{
    public function __construct(
        private readonly AnonymousAuthors $authors,
        private readonly CorePostPolicy $core
    ) {
    }

    public function edit(User $actor, Post $post): ?string
    {
        return ($own = $this->asAuthor($actor, $post)) ? $this->core->edit($actor, $own) : null;
    }

    public function hide(User $actor, Post $post): ?string
    {
        return ($own = $this->asAuthor($actor, $post)) ? $this->core->hide($actor, $own) : null;
    }

    // Each of these would put the author's name on their own post.
    public function like(User $actor, Post $post): ?string
    {
        return $this->denyAuthor($actor, $post);
    }

    public function flag(User $actor, Post $post): ?string
    {
        return $this->denyAuthor($actor, $post);
    }

    public function react(User $actor, Post $post): ?string
    {
        return $this->denyAuthor($actor, $post);
    }

    public function vote(User $actor, Post $post): ?string
    {
        return $this->denyAuthor($actor, $post);
    }

    private function denyAuthor(User $actor, Post $post): ?string
    {
        return $this->authors->isAuthor($post, $actor) ? $this->deny() : null;
    }

    private function asAuthor(User $actor, Post $post): ?Post
    {
        if (! $record = $this->authors->ownPost($post, $actor)) {
            return null;
        }

        $post->loadMissing('discussion');

        $own = clone $post;
        $own->user_id = $actor->id;

        if ($record['hid_post'] && $own->hidden_user_id === null) {
            $own->hidden_user_id = $actor->id;
        }

        return $own;
    }
}
