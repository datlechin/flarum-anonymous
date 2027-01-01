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

use Flarum\User\User;
use Illuminate\Database\Query\Builder;

class StartedAnonymouslyBy
{
    // By the first post's number: a discussion doesn't know its first post until that is saved.
    public static function apply(Builder $query, User $actor): void
    {
        $query->select('posts.discussion_id')
            ->from('anonymous_authors')
            ->join('posts', 'posts.id', '=', 'anonymous_authors.post_id')
            ->where('anonymous_authors.user_id', $actor->id)
            ->where('posts.number', 1);
    }
}
