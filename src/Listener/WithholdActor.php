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
use Datlechin\Anonymous\AnonymousLabels;
use Datlechin\Anonymous\AnonymousUser;
use Flarum\Discussion\Event as DiscussionEvent;
use Flarum\Post\Event as PostEvent;

class WithholdActor
{
    public function __construct(
        private readonly AnonymousAuthors $authors,
        private readonly AnonymousLabels $labels
    ) {
    }

    public function handle(PostEvent\Posted|PostEvent\Hidden|PostEvent\Restored|PostEvent\Revised|DiscussionEvent\Started|DiscussionEvent\Renamed|DiscussionEvent\Hidden|DiscussionEvent\Restored $event): void
    {
        $subject = $event->post ?? $event->discussion;

        if (! $event->actor || ! $this->authors->isAuthor($subject, $event->actor)) {
            return;
        }

        $event->actor = $event instanceof PostEvent\Revised
            ? AnonymousUser::numbered($this->labels->get($event->post->id))
            : null;
    }
}
