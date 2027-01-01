<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Job;

use Datlechin\Anonymous\AnonymousAuthors;
use Flarum\Mentions\Notification\PostMentionedBlueprint;
use Flarum\Notification\NotificationSyncer;
use Flarum\Post\Post;
use Flarum\Queue\AbstractJob;
use Flarum\User\User;

class SendReplyNotifications extends AbstractJob
{
    /** @param int[] $mentioned */
    public function __construct(
        protected Post $reply,
        protected array $mentioned
    ) {
        parent::__construct();
    }

    public function handle(NotificationSyncer $notifications, AnonymousAuthors $authors): void
    {
        foreach (Post::query()->whereIn('id', $this->mentioned)->whereNull('user_id')->get() as $post) {
            $author = User::query()->find($authors->authorOf($post));

            if ($author && $author->id !== $this->reply->user_id && $this->reply->isVisibleTo($author)) {
                $notifications->sync(new PostMentionedBlueprint($post, $this->reply), [$author]);
            }
        }
    }
}
