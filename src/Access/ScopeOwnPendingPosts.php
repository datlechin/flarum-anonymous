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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

class ScopeOwnPendingPosts
{
    public function __invoke(User $actor, Builder $query): void
    {
        $query->orWhere(fn (Builder $query) => $query
            ->where('posts.is_approved', false)
            ->whereIn('posts.id', fn (QueryBuilder $query) => $query->select('post_id')->from('anonymous_authors')->where('user_id', $actor->id)));
    }
}
