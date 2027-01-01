<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Api\Resource;

use Carbon\Carbon;
use Datlechin\Anonymous\AnonymousAuthors;
use Datlechin\Anonymous\Event\AuthorWasRevealed;
use Datlechin\Anonymous\Reveal;
use Flarum\Api\Context as FlarumContext;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Http\SlugManager;
use Flarum\Post\Post;
use Flarum\User\Exception\PermissionDeniedException;
use Flarum\User\User;
use Tobyz\JsonApiServer\Context;

/** @extends AbstractDatabaseResource<Reveal> */
class RevealResource extends AbstractDatabaseResource
{
    public function __construct(
        private readonly AnonymousAuthors $authors,
        private readonly SlugManager $slugs
    ) {
    }

    public function type(): string
    {
        return 'anonymous-reveals';
    }

    public function model(): string
    {
        return Reveal::class;
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Create::make()
                ->authenticated()
                ->can('datlechin-anonymous.reveal'),
            Endpoint\Index::make()
                ->authenticated()
                ->can('datlechin-anonymous.reveal')
                ->defaultInclude(['actor', 'post', 'post.discussion'])
                ->eagerLoad(['actor.groups', 'post.discussion.state'])
                ->defaultSort('-createdAt')
                ->paginate(),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\Str::make('reason')
                ->description('Why the author had to be known. Everyone who can see who wrote anonymous posts can read it.')
                ->requiredOnCreate()
                ->writableOnCreate()
                ->maxLength(500),
            Schema\DateTime::make('createdAt'),
            Schema\Arr::make('author')
                ->description('Who wrote the post, null when their account is gone. Only in the response to the request that reveals it: the log never says who it was.')
                ->nullable()
                ->visible(fn (Reveal $reveal, FlarumContext $context): bool => $context->creating(self::class))
                ->get(fn (Reveal $reveal): ?array => $this->author($reveal)),
            Schema\Str::make('ipAddress')
                ->description('The address the post was sent from, for 90 days. Only in the response to the request that reveals it.')
                ->nullable()
                ->visible(fn (Reveal $reveal, FlarumContext $context): bool => $context->creating(self::class))
                ->get(fn (Reveal $reveal): ?string => $reveal->post ? $this->authors->ipOf($reveal->post) : null),

            Schema\Relationship\ToOne::make('post')
                ->includable()
                ->requiredOnCreate()
                ->writableOnCreate()
                ->set(function (Reveal $reveal, Post $post): void {
                    if (! $this->authors->isAnonymous($post)) {
                        throw new PermissionDeniedException();
                    }

                    $reveal->post()->associate($post);
                }),
            Schema\Relationship\ToOne::make('actor')
                ->type('users')
                ->includable(),
        ];
    }

    public function sorts(): array
    {
        return [SortColumn::make('createdAt')];
    }

    public function creating(object $model, Context $context): ?object
    {
        $model->actor_id = $context->getActor()->id;
        $model->created_at = Carbon::now();

        return $model;
    }

    public function created(object $model, Context $context): ?object
    {
        $this->events->dispatch(new AuthorWasRevealed($model, $context->getActor()));

        return $model;
    }

    /** @return array{id: string, username: string, displayName: string, slug: string, avatarUrl: ?string}|null */
    private function author(Reveal $reveal): ?array
    {
        $user = $reveal->post ? User::query()->find($this->authors->authorOf($reveal->post)) : null;

        return $user ? [
            'id' => (string) $user->id,
            'username' => $user->username,
            'displayName' => $user->display_name,
            'slug' => $this->slugs->forResource(User::class)->toSlug($user),
            'avatarUrl' => $user->avatar_url,
        ] : null;
    }
}
