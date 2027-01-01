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
use Flarum\Api\Endpoint;
use Flarum\Api\Resource;
use Flarum\Api\Schema;
use Flarum\Approval\Event\PostWasApproved;
use Flarum\Audit\Extend\Audit;
use Flarum\Discussion\Discussion;
use Flarum\Discussion\Event\Saving as DiscussionSaving;
use Flarum\Extend;
use Flarum\Gdpr\Events\Exported;
use Flarum\Gdpr\Events\Exporting;
use Flarum\Gdpr\Extend\UserData;
use Flarum\Post\Event\Posted;
use Flarum\Post\Event\Restored;
use Flarum\Post\Event\Revised;
use Flarum\Post\Event\Saving as PostSaving;
use Flarum\Post\Post;
use Flarum\Tags\Api\Resource\TagResource;
use Flarum\Tags\Tag;
use Illuminate\Console\Scheduling\Event as ScheduledCommand;
use s9e\TextFormatter\Configurator;
use s9e\TextFormatter\Renderer;

return [
    (new Extend\Frontend('forum'))
        ->js(__DIR__.'/js/dist/forum.js')
        ->jsDirectory(__DIR__.'/js/dist/forum')
        ->css(__DIR__.'/less/forum.less'),

    (new Extend\Frontend('admin'))
        ->js(__DIR__.'/js/dist/admin.js')
        ->css(__DIR__.'/less/admin.less'),

    new Extend\Locales(__DIR__.'/locale'),

    (new Extend\ServiceProvider())
        ->register(AnonymousServiceProvider::class),

    (new Extend\Policy())
        ->modelPolicy(Post::class, Access\PostPolicy::class)
        ->modelPolicy(Discussion::class, Access\DiscussionPolicy::class),

    (new Extend\ModelVisibility(Discussion::class))
        ->scope(Access\ScopeOwnHiddenDiscussions::class, 'hide'),

    (new Extend\ThrottleApi())
        ->set('datlechin-anonymous', AnonymousPostThrottler::class),

    (new Extend\Event())
        ->listen(PostSaving::class, Listener\RequirePermission::class)
        ->listen(DiscussionSaving::class, Listener\RequirePermission::class),

    (new Extend\Console())
        ->command(Console\ClearIpAddresses::class)
        ->schedule(Console\ClearIpAddresses::class, function (ScheduledCommand $event): void {
            $event->daily()->withoutOverlapping();
        }),

    (new Extend\Notification())
        ->beforeSending(Notification\NameAnonymousAuthors::class),

    (new Extend\ApiResource(Resource\PostResource::class))
        ->fields(Api\PostFields::class)
        ->endpoint(Endpoint\Index::class, fn (Endpoint\Index $endpoint): Endpoint\Index => $endpoint->after(Api\PreloadLabels::class)),

    (new Extend\ApiResource(Resource\DiscussionResource::class))
        ->fields(Api\DiscussionFields::class),

    (new Extend\ApiResource(Resource\ForumResource::class))
        ->fields(fn (): array => [
            Schema\Boolean::make('canStartDiscussionAnonymously')
                ->get(fn (object $forum, Context $context): bool => resolve(AnonymousPosting::class)->canStartSomewhere($context->getActor())),
            Schema\Boolean::make('canRevealAnonymousAuthors')
                ->get(fn (object $forum, Context $context): bool => $context->getActor()->hasPermission('datlechin-anonymous.reveal')),
            Schema\Boolean::make('canBlockAnonymousAuthors')
                ->get(fn (object $forum, Context $context): bool => $context->getActor()->hasPermission('datlechin-anonymous.block')),
        ]),

    (new Extend\ApiResource(Resource\NotificationResource::class))
        ->fields(Api\NotificationFields::class),

    new Extend\ApiResource(Api\Resource\RevealResource::class),
    new Extend\ApiResource(Api\Resource\BlockResource::class),

    (new Extend\Conditional())
        ->whenExtensionEnabled('flarum-approval', fn (): array => [
            (new Extend\ModelVisibility(Post::class))
                ->scope(Access\ScopeOwnPendingPosts::class, 'viewPrivate'),
            (new Extend\ModelVisibility(Discussion::class))
                ->scope(Access\ScopeOwnPendingDiscussions::class, 'viewPrivate')
                ->scope(Access\ScopeOwnPendingDiscussions::class, 'viewEmpty'),
        ])
        ->whenExtensionEnabled('flarum-mentions', fn (): array => [
            (new Extend\Event())
                ->listen(Posted::class, Listener\NotifyAnonymousAuthors::class)
                ->listen(Restored::class, Listener\NotifyAnonymousAuthors::class)
                ->listen(Revised::class, Listener\NotifyAnonymousAuthors::class)
                ->listen(PostWasApproved::class, Listener\NotifyAnonymousAuthors::class),
            (new Extend\Formatter())
                ->configure(fn (Configurator $config) => resolve(Formatter\LabelPostMentions::class)->configure($config))
                ->render(fn (Renderer $renderer, mixed $context, string $xml): string => resolve(Formatter\LabelPostMentions::class)->render($renderer, $context, $xml))
                ->unparse(fn (mixed $context, string $text): string => resolve(Formatter\LabelPostMentions::class)->unparse($context, $text)),
        ])
        ->whenExtensionEnabled('flarum-tags', fn (): array => [
            (new Extend\ApiResource(TagResource::class))
                ->fields(fn (): array => [
                    Schema\Boolean::make('canStartAnonymously')
                        ->get(fn (Tag $tag, Context $context): bool => resolve(AnonymousPosting::class)->canStart($context->getActor(), [$tag])),
                ]),
        ])
        ->whenExtensionEnabled('flarum-audit', fn (): array => [
            (new Audit())
                ->listen(Event\AuthorWasRevealed::class, 'anonymous.revealed', fn (Event\AuthorWasRevealed $event): array => [
                    'discussion_id' => $event->reveal->post?->discussion_id,
                    'post_id' => $event->reveal->post_id,
                    'reason' => $event->reveal->reason,
                ])
                ->listen(Event\AuthorWasBlocked::class, 'anonymous.blocked', fn (Event\AuthorWasBlocked $event): array => [
                    'discussion_id' => $event->post?->discussion_id,
                    'post_id' => $event->post?->id,
                ])
                ->listen(Event\AuthorWasUnblocked::class, 'anonymous.unblocked', fn (Event\AuthorWasUnblocked $event): array => [
                    'discussion_id' => $event->post?->discussion_id,
                    'post_id' => $event->post?->id,
                ]),
        ])
        ->whenExtensionEnabled('flarum-gdpr', fn (): array => [
            (new UserData())
                ->addType(Gdpr\AnonymousPosts::class),
            (new Extend\Event())
                ->listen(Exporting::class, Gdpr\ExportAccess::class)
                ->listen(Exported::class, Gdpr\ExportAccess::class),
        ])
        ->whenExtensionEnabled('fof-upload', fn (): array => [
            (new Extend\Event())
                ->listen(Posted::class, Listener\DisownUploads::class)
                ->listen(Revised::class, Listener\DisownUploads::class),
        ]),
];
