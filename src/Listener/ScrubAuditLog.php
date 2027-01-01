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
use Flarum\Audit\AuditLog;

class ScrubAuditLog
{
    /**
     * A missing name here would tell more than the name: that a moderator wrote
     * the post, or which of a public poll's voters did.
     */
    private const KEPT = [
        'anonymous.blocked',
        'anonymous.revealed',
        'anonymous.unblocked',
        'discussion.approved',
        'discussion.locked',
        'discussion.stickied',
        'discussion.tagged',
        'discussion.unlocked',
        'discussion.unstickied',
        'poll.voted',
        'post.approved',
        'post.dismissed_flags',
    ];

    public function __construct(private readonly AnonymousAuthors $authors)
    {
    }

    public function handle(AuditLog $log): void
    {
        if (! $log->actor_id || in_array($log->action, self::KEPT, true) || ! ($log->post_id || $log->discussion_id)) {
            return;
        }

        if ($this->authors->findAuthor($log->post_id, $log->discussion_id) !== (int) $log->actor_id) {
            return;
        }

        $log->setAttribute('actor_id', null);
        $log->setAttribute('ip_address', null);
        $log->setAttribute('payload', $log->payload + ['anonymous' => true]);
    }
}
