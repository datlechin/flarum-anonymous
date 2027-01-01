<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Event;

use Flarum\Post\Post;
use Flarum\User\User;

class AuthorWasUnblocked
{
    public function __construct(
        public readonly ?Post $post,
        public readonly User $actor
    ) {
    }
}
