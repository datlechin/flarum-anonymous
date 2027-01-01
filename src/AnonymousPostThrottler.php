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

use Carbon\Carbon;
use Flarum\Http\RequestUtil;
use Flarum\Post\PostCreationThrottler;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Arr;
use Psr\Http\Message\ServerRequestInterface;

// Core's own looks posts up by their author, and these have none.
class AnonymousPostThrottler
{
    public function __construct(private readonly ConnectionInterface $db)
    {
    }

    public function __invoke(ServerRequestInterface $request): ?bool
    {
        $route = $request->getAttribute('routeName');

        if (! in_array($route, ['discussions.create', 'posts.create'], true)
            && ! ($route === 'posts.update' && Arr::has((array) $request->getParsedBody(), 'data.attributes.content'))) {
            return null;
        }

        $since = Carbon::now()->subSeconds(PostCreationThrottler::$timeout);

        return $this->db->table('anonymous_authors')
            ->join('posts', 'posts.id', '=', 'anonymous_authors.post_id')
            ->where('anonymous_authors.user_id', RequestUtil::getActor($request)->id)
            ->where(fn ($query) => $query->where('posts.created_at', '>=', $since)->orWhere('posts.edited_at', '>=', $since))
            ->exists() ?: null;
    }
}
