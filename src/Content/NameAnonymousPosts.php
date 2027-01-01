<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Content;

use Datlechin\Anonymous\AnonymousUser;
use Illuminate\Contracts\View\View;

// For the discussion page served without JavaScript, which names a post's user
// resource or calls them deleted.
class NameAnonymousPosts
{
    private const TYPE = 'anonymous';

    public function compose(View $view): void
    {
        $data = $view->getData();
        $getResource = $data['getResource'];

        $view->with([
            'posts' => array_map($this->addUser(...), $data['posts']),
            'getResource' => fn (object $link): ?object => $link->type === self::TYPE
                ? (object) ['attributes' => (object) ['displayName' => AnonymousUser::numbered($link->id)->display_name]]
                : $getResource($link),
        ]);
    }

    // On a copy: the page's payload holds the same objects.
    private function addUser(object $post): object
    {
        if (! ($post->attributes->isAnonymous ?? false)) {
            return $post;
        }

        $post = clone $post;
        $post->relationships = clone $post->relationships;
        $post->relationships->user = (object) ['data' => (object) ['type' => self::TYPE, 'id' => $post->attributes->anonymousNumber]];

        return $post;
    }
}
