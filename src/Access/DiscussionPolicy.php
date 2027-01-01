<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Access;

use Datlechin\Anonymous\AnonymousAuthors;
use Flarum\Discussion\Access\DiscussionPolicy as CoreDiscussionPolicy;
use Flarum\Discussion\Discussion;
use Flarum\Extension\ExtensionManager;
use Flarum\Tags\Access\DiscussionPolicy as TagsDiscussionPolicy;
use Flarum\User\Access\AbstractPolicy;
use Flarum\User\User;

class DiscussionPolicy extends AbstractPolicy
{
    public function __construct(
        private readonly AnonymousAuthors $authors,
        private readonly CoreDiscussionPolicy $core,
        private readonly ExtensionManager $extensions
    ) {
    }

    public function rename(User $actor, Discussion $discussion): ?string
    {
        return $this->decide($actor, $discussion, 'rename');
    }

    public function hide(User $actor, Discussion $discussion): ?string
    {
        return $this->decide($actor, $discussion, 'hide');
    }

    public function tag(User $actor, Discussion $discussion): ?string
    {
        return $discussion->user_id === $actor->id ? $this->decide($actor, $discussion, 'tag') : null;
    }

    private function decide(User $actor, Discussion $discussion, string $ability): ?string
    {
        if ($record = $this->authors->ownPost($discussion, $actor)) {
            return $this->allowStarter($actor, $discussion, $ability, $record['hid_discussion']);
        }

        if (! $actor->exists || $discussion->user_id !== $actor->id || $discussion->participant_count > 1 || ! $this->authors->othersJoined($discussion, $actor)) {
            return null;
        }

        $joined = clone $discussion;
        $joined->participant_count = 2;

        if ($this->allows($actor, $joined, $ability)) {
            return null;
        }

        $somebodyElses = clone $discussion;
        $somebodyElses->user_id = null;

        return $actor->can($ability, $somebodyElses) ? null : $this->deny();
    }

    private function allowStarter(User $actor, Discussion $discussion, string $ability, bool $hidByStarter): ?string
    {
        $own = clone $discussion;
        $own->user_id = $actor->id;
        $own->participant_count = 1 + $discussion->participant_count + ($this->authors->othersJoined($discussion, $actor) ? 1 : 0);

        if ($hidByStarter && $own->hidden_user_id === null) {
            $own->hidden_user_id = $actor->id;
        }

        // In a restricted tag, flarum/tags denies what it only allows the author it knows.
        return $this->allows($actor, $own, $ability) ? $this->forceAllow() : null;
    }

    private function allows(User $actor, Discussion $discussion, string $ability): bool
    {
        if ($ability !== 'tag' && $this->core->{$ability}($actor, $discussion) === self::ALLOW) {
            return true;
        }

        return $this->extensions->isEnabled('flarum-tags')
            && resolve(TagsDiscussionPolicy::class)->{$ability}($actor, $discussion) === self::ALLOW;
    }
}
