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
use Datlechin\Anonymous\AnonymousAuthors;
use Datlechin\Anonymous\AnonymousLabels;
use Datlechin\Anonymous\AnonymousPosting;
use Flarum\Api\Context;
use Flarum\Api\Resource\DiscussionResource;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use Flarum\User\User;

class DiscussionFields
{
    public function __construct(
        private readonly AnonymousAuthors $authors,
        private readonly AnonymousLabels $labels,
        private readonly AnonymousPosting $posting
    ) {
    }

    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('isAnonymous')
                ->description('Whether it was started anonymously. Set it to true when creating a discussion to hide your name.')
                ->writableOnCreate()
                ->get(function (Discussion $discussion): bool|Closure {
                    if ($discussion->user_id !== null || ! $discussion->first_post_id) {
                        return false;
                    }

                    $number = $this->labels->defer($discussion->first_post_id);

                    return fn (): bool => $number() !== null;
                })
                ->set(function (Discussion $discussion, bool $value): void {
                    if ($value) {
                        $this->authors->request($discussion);
                    }
                }),
            Schema\Integer::make('anonymousNumber')
                ->description('The anonymous number of whoever started the discussion.')
                ->nullable()
                ->get(fn (Discussion $discussion): ?Closure => $discussion->user_id === null && $discussion->first_post_id
                    ? $this->labels->defer($discussion->first_post_id)
                    : null),
            Schema\Integer::make('lastPostedAnonymousNumber')
                ->description('The anonymous number of the latest post\'s author.')
                ->nullable()
                ->get(fn (Discussion $discussion): ?Closure => $discussion->last_posted_user_id === null && $discussion->last_post_id
                    ? $this->labels->defer($discussion->last_post_id)
                    : null),
            Schema\Boolean::make('canReplyAnonymously')
                ->get(fn (Discussion $discussion, Context $context): bool => $this->posting->canReply($context->getActor(), $discussion)),
            Schema\Boolean::make('hasPostedAnonymously')
                ->description('Whether you have posted anonymously in it. Only on a single discussion.')
                ->visible(fn (Discussion $discussion, Context $context): bool => $context->showing(DiscussionResource::class) && $context->getActor()->exists)
                ->get(fn (Discussion $discussion, Context $context): bool => $this->lastAnonymousPost($discussion, $context->getActor()) !== null),
            Schema\Boolean::make('lastPostedAnonymously')
                ->description('Whether your latest post in it is anonymous. Only on a single discussion.')
                ->visible(fn (Discussion $discussion, Context $context): bool => $context->showing(DiscussionResource::class) && $context->getActor()->exists)
                ->get(function (Discussion $discussion, Context $context): bool {
                    $anonymous = $this->lastAnonymousPost($discussion, $context->getActor());

                    return $anonymous !== null
                        && $anonymous > (int) $discussion->posts()->where('type', 'comment')->where('user_id', $context->getActor()->id)->max('id');
                }),
        ];
    }

    private function lastAnonymousPost(Discussion $discussion, User $actor): ?int
    {
        $ids = array_keys(array_filter($this->authors->ownPosts($actor), fn (array $post): bool => $post['discussion_id'] === $discussion->id));

        return $ids ? max($ids) : null;
    }
}
