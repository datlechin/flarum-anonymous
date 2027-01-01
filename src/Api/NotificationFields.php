<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Api;

use Closure;
use Datlechin\Anonymous\AnonymousLabels;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use Flarum\Notification\Notification;
use Flarum\Post\Post;

class NotificationFields
{
    public function __construct(private readonly AnonymousLabels $labels)
    {
    }

    public function __invoke(): array
    {
        return [
            Schema\Integer::make('anonymousNumber')
                ->description('The anonymous number of whoever caused the notification.')
                ->nullable()
                ->get(fn (Notification $notification): ?Closure => $notification->from_user_id === null ? $this->number($notification) : null),
        ];
    }

    /** @return (Closure(): ?int)|null */
    private function number(Notification $notification): ?Closure
    {
        $subject = $notification->subject;
        $number = $notification->data['replyNumber'] ?? $notification->data['postNumber'] ?? null;

        return match (true) {
            $subject instanceof Post && ! $number => $this->labels->defer($subject->id),
            $subject instanceof Post => $this->labels->deferInDiscussion($subject->discussion_id, $number),
            $subject instanceof Discussion => $this->labels->deferInDiscussion($subject->id, $number ?? 1),
            default => null,
        };
    }
}
