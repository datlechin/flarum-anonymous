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
use Flarum\Discussion\Event\Started;
use Flarum\Post\Event\Posted;

// Subscriptions follows for the event's actor, who is about to be withheld.
class FollowForAuthor
{
    public function __construct(private readonly AnonymousAuthors $authors)
    {
    }

    public function handle(Posted|Started $event): void
    {
        $subject = $event instanceof Posted ? $event->post : $event->discussion;
        $preference = $event instanceof Posted ? 'followAfterReply' : 'followAfterCreate';

        if (! $event->actor?->getPreference($preference) || ! $this->authors->isAuthor($subject, $event->actor)) {
            return;
        }

        $state = ($event instanceof Posted ? $event->post->discussion : $event->discussion)->stateFor($event->actor);
        $state->setAttribute('subscription', 'follow');
        $state->save();
    }
}
