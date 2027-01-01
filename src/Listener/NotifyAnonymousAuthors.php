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

use Datlechin\Anonymous\Job\SendReplyNotifications;
use Flarum\Approval\Event\PostWasApproved;
use Flarum\Post\CommentPost;
use Flarum\Post\Event\Posted;
use Flarum\Post\Event\Restored;
use Flarum\Post\Event\Revised;
use Illuminate\Contracts\Queue\Queue;
use Illuminate\Database\ConnectionInterface;
use s9e\TextFormatter\Utils;

class NotifyAnonymousAuthors
{
    public function __construct(
        private readonly Queue $queue,
        private readonly ConnectionInterface $db
    ) {
    }

    public function handle(Posted|Restored|Revised|PostWasApproved $event): void
    {
        $content = $event->post instanceof CommentPost ? $event->post->parsed_content : null;
        $ids = $content ? array_map(intval(...), Utils::getAttributeValues($content, 'POSTMENTION', 'id')) : [];

        if ($ids && $this->db->table('anonymous_posts')->whereIn('post_id', $ids)->exists()) {
            $this->queue->push(new SendReplyNotifications($event->post, $ids));
        }
    }
}
