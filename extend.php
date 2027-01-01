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

use Flarum\Api\Context;
use Flarum\Api\Resource;
use Flarum\Api\Schema;
use Flarum\Discussion\Discussion;
use Flarum\Extend;
use Flarum\Post\Post;

return [
    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\ServiceProvider())
        ->register(AnonymousServiceProvider::class),

    (new Extend\Notification())
        ->beforeSending(Notification\NameAnonymousAuthors::class),

    (new Extend\ApiResource(Resource\PostResource::class))
        ->fields(fn (): array => [
            Schema\Boolean::make('isAnonymous')
                ->hidden()
                ->writableOnCreate()
                ->set(function (Post $post, bool $value, Context $context): void {
                    if ($value) {
                        resolve(AnonymousAuthors::class)->request($post);
                    }
                }),
        ]),

    (new Extend\ApiResource(Resource\DiscussionResource::class))
        ->fields(fn (): array => [
            Schema\Boolean::make('isAnonymous')
                ->hidden()
                ->writableOnCreate()
                ->set(function (Discussion $discussion, bool $value, Context $context): void {
                    if ($value) {
                        resolve(AnonymousAuthors::class)->request($discussion);
                    }
                }),
        ]),
];
