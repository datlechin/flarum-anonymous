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

use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Tags\Tag;
use Flarum\User\User;
use Illuminate\Database\ConnectionInterface;
use WeakMap;

class AnonymousPosting
{
    /** @var WeakMap<User, bool> */
    private WeakMap $blocked;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly AnonymousAuthors $authors,
        private readonly ExtensionManager $extensions
    ) {
        $this->blocked = new WeakMap();
    }

    /** @param iterable<Tag> $tags */
    public function canStart(User $actor, iterable $tags = []): bool
    {
        if (! $actor->exists) {
            return false;
        }

        $any = false;

        foreach ($tags as $tag) {
            $any = true;

            if ($actor->cannot('discussion.startAnonymously', $tag)) {
                return false;
            }
        }

        return ($any || $actor->hasPermission('discussion.startAnonymously')) && ! $this->isBlocked($actor);
    }

    // In at least one tag, if not everywhere.
    public function canStartSomewhere(User $actor): bool
    {
        return $actor->exists
            && ($this->extensions->isEnabled('flarum-tags') ? $actor->hasPermissionLike('discussion.startAnonymously') : $actor->hasPermission('discussion.startAnonymously'))
            && ! $this->isBlocked($actor);
    }

    // Whoever started anonymously can always go on that way: replying by name would unmask them.
    public function canReply(User $actor, Discussion $discussion): bool
    {
        return $actor->exists
            && ($actor->can('replyAnonymously', $discussion) || $this->authors->isAuthor($discussion, $actor))
            && ! $this->isBlocked($actor);
    }

    private function isBlocked(User $actor): bool
    {
        return $this->blocked[$actor] ??= $this->db->table('anonymous_blocks')->where('user_id', $actor->id)->exists();
    }
}
