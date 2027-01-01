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

class ScopeOwnPendingDiscussions
{
    public function __invoke(User $actor, Builder $query): void
    {
        $query->orWhere(fn (Builder $query) => $query
            ->where('discussions.is_approved', false)
            ->whereIn('discussions.id', fn (QueryBuilder $query) => StartedAnonymouslyBy::apply($query, $actor)));
    }
}
