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
use Flarum\Post\Event\Posted;
use Flarum\Post\Event\Revised;
use FoF\Upload\File;

class DisownUploads
{
    public function __construct(private readonly AnonymousAuthors $authors)
    {
    }

    public function handle(Posted|Revised $event): void
    {
        if ($event->post->user_id !== null || ! $author = $this->authors->authorOf($event->post)) {
            return;
        }

        File::query()
            ->where('actor_id', $author)
            ->whereHas('posts', fn ($query) => $query->where('posts.id', $event->post->id))
            ->update(['actor_id' => null]);
    }
}
