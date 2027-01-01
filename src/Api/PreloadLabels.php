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

use Datlechin\Anonymous\AnonymousLabels;
use Flarum\Api\Context;
use Flarum\Post\Post;

// Rendering a post needs the labels of those it mentions, before the serializer gets to the deferred ones.
class PreloadLabels
{
    public function __construct(private readonly AnonymousLabels $labels)
    {
    }

    /**
     * @param iterable<Post> $posts
     * @return iterable<Post>
     */
    public function __invoke(Context $context, iterable $posts): iterable
    {
        foreach ($posts as $post) {
            $this->labels->defer($post->id);

            if ($post->relationLoaded('mentionsPosts')) {
                $post->getRelation('mentionsPosts')->each(fn (Post $mentioned) => $this->labels->defer($mentioned->id));
            }
        }

        return $posts;
    }
}
