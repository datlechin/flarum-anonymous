<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Listener;

use Datlechin\Anonymous\AnonymousAuthors;
use FoF\Polls\Poll;

class DisownPoll
{
    public function __construct(private readonly AnonymousAuthors $authors)
    {
    }

    public function handle(Poll $poll): void
    {
        if ($poll->post_id && $poll->user_id && $this->authors->findAuthor($poll->post_id) === (int) $poll->user_id) {
            $poll->setAttribute('user_id', null);
            $poll->unsetRelation('user');
        }
    }
}
