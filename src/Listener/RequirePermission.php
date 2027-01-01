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
use Datlechin\Anonymous\AnonymousPosting;
use Flarum\Discussion\Event\Saving as DiscussionSaving;
use Flarum\Extension\ExtensionManager;
use Flarum\Post\Event\Saving as PostSaving;
use Flarum\Tags\Tag;
use Flarum\User\Exception\PermissionDeniedException;

// Not in the field's `writable`: a scheduled draft drops what its author may no
// longer write, and would be posted by name.
class RequirePermission
{
    public function __construct(
        private readonly AnonymousAuthors $authors,
        private readonly AnonymousPosting $posting,
        private readonly ExtensionManager $extensions
    ) {
    }

    public function handle(PostSaving|DiscussionSaving $event): void
    {
        $model = $event instanceof PostSaving ? $event->post : $event->discussion;

        if ($model->exists || ! $this->authors->isRequested($model)) {
            return;
        }

        $allowed = $event instanceof PostSaving
            ? $this->posting->canReply($event->actor, $event->post->discussion)
            : $this->posting->canStart($event->actor, $this->tags($event->data));

        if (! $allowed) {
            throw new PermissionDeniedException();
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return iterable<Tag>
     */
    private function tags(array $data): iterable
    {
        $ids = array_column((array) ($data['relationships']['tags']['data'] ?? []), 'id');

        return $ids && $this->extensions->isEnabled('flarum-tags') ? Tag::query()->with('parent')->whereIn('id', $ids)->get() : [];
    }
}
