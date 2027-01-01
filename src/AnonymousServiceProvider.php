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

use Flarum\Discussion\Discussion;
use Flarum\Discussion\Event as DiscussionEvent;
use Flarum\Foundation\AbstractServiceProvider;
use Flarum\Post\Event as PostEvent;
use Flarum\Post\Post;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\View\Factory;

class AnonymousServiceProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(AnonymousLabels::class);
        $this->container->singleton(AnonymousAuthors::class);
        $this->container->singleton(AnonymousPosting::class);
        $this->container->singleton(Gdpr\ExportAccess::class);
    }

    public function boot(Dispatcher $events, AnonymousAuthors $authors, Factory $view): void
    {
        $view->composer('flarum.forum::frontend.content.discussion', Content\NameAnonymousPosts::class);

        // Eloquent names its events after the concrete class, and there is one per post type.
        $events->listen('eloquent.creating: *', function (string $event, array $payload) use ($authors): void {
            if ($payload[0] instanceof Post || $payload[0] instanceof Discussion) {
                $authors->withhold($payload[0]);
            }
        });

        $events->listen('eloquent.created: *', function (string $event, array $payload) use ($authors): void {
            if ($payload[0] instanceof Post) {
                $authors->record($payload[0]);
            }
        });

        $events->listen('eloquent.saving: *', function (string $event, array $payload) use ($authors): void {
            if ($payload[0] instanceof Post || $payload[0] instanceof Discussion) {
                $authors->protect($payload[0]);
            }
        });

        $events->listen('eloquent.creating: Flarum\Audit\AuditLog', fn (object $log) => $this->container->make(Listener\ScrubAuditLog::class)->handle($log));
        $events->listen('eloquent.saving: FoF\Polls\Poll', fn (object $poll) => $this->container->make(Listener\DisownPoll::class)->handle($poll));

        // Extend\Event adds its listeners once every provider has booted, so these
        // run after core's own and before any other extension's.
        $events->listen([PostEvent\Posted::class, DiscussionEvent\Started::class], Listener\FollowForAuthor::class);

        $events->listen([
            PostEvent\Posted::class,
            PostEvent\Hidden::class,
            PostEvent\Restored::class,
            PostEvent\Revised::class,
            DiscussionEvent\Started::class,
            DiscussionEvent\Renamed::class,
            DiscussionEvent\Hidden::class,
            DiscussionEvent\Restored::class,
        ], Listener\WithholdActor::class);
    }
}
