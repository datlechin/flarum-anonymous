<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Notification;

use Datlechin\Anonymous\AnonymousAuthors;
use Datlechin\Anonymous\AnonymousLabels;
use Datlechin\Anonymous\AnonymousUser;
use Flarum\Notification\Blueprint\BlueprintInterface;
use Flarum\Post\Post;
use Flarum\User\User;

class NameAnonymousAuthors
{
    public function __construct(
        private readonly AnonymousAuthors $authors,
        private readonly AnonymousLabels $labels
    ) {
    }

    /**
     * @param User[] $recipients
     * @return User[]
     */
    public function __invoke(BlueprintInterface $blueprint, array $recipients): array
    {
        foreach (get_object_vars($blueprint) as $property => $post) {
            if (! $post instanceof Post || $post->user_id || ! $number = $this->labels->get($post->id)) {
                continue;
            }

            // Emails print the author's name without checking that there is one. On a copy,
            // since the request may still have to answer with the post itself.
            $post = clone $post;
            $post->setRelation('user', AnonymousUser::numbered($number));
            $blueprint->{$property} = $post;

            if ($blueprint->getFromUser() === $post->user) {
                $recipients = array_filter($recipients, fn (User $user): bool => ! $this->authors->isAuthor($post, $user));
            }
        }

        return array_values($recipients);
    }
}
