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
use Flarum\Api\Context;
use Flarum\Api\Schema;
use Flarum\Post\Post;

class PostFields
{
    public function __construct(
        private readonly AnonymousAuthors $authors,
        private readonly AnonymousLabels $labels
    ) {
    }

    public function __invoke(): array
    {
        return [
            Schema\Boolean::make('isAnonymous')
                ->description('Whether the author chose not to show their name. Set it to true when creating a post to hide yours.')
                ->writableOnCreate()
                ->get(function (Post $post): bool|Closure {
                    if ($post->user_id !== null) {
                        return false;
                    }

                    $number = $this->labels->defer($post->id);

                    return fn (): bool => $number() !== null;
                })
                ->set(function (Post $post, bool $value): void {
                    if ($value) {
                        $this->authors->request($post);
                    }
                }),
            Schema\Integer::make('anonymousNumber')
                ->description('Tells the anonymous authors of a discussion apart. The same person keeps their number within it.')
                ->nullable()
                ->get(fn (Post $post): ?Closure => $post->user_id === null ? $this->labels->defer($post->id) : null),
            Schema\Boolean::make('isOwnAnonymous')
                ->description('Present on your own anonymous posts, for you only.')
                ->visible(fn (Post $post, Context $context): bool => $this->authors->isAuthor($post, $context->getActor()))
                ->get(fn (): bool => true),
            Schema\Integer::make('anonymousBlockId')
                ->description('The block made from this post, for those who can block its author.')
                ->nullable()
                ->visible(fn (Post $post, Context $context): bool => $post->user_id === null && $context->getActor()->hasPermission('datlechin-anonymous.block'))
                ->get(fn (Post $post): Closure => $this->labels->deferBlock($post->id)),
        ];
    }
}
