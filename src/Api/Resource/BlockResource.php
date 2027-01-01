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
use Datlechin\Anonymous\AnonymousLabels;
use Datlechin\Anonymous\Block;
use Datlechin\Anonymous\Event\AuthorWasBlocked;
use Datlechin\Anonymous\Event\AuthorWasUnblocked;
use Flarum\Api\Endpoint;
use Flarum\Api\Resource\AbstractDatabaseResource;
use Flarum\Api\Schema;
use Flarum\Api\Sort\SortColumn;
use Flarum\Foundation\ValidationException;
use Flarum\Locale\TranslatorInterface;
use Flarum\Post\Post;
use Flarum\User\Exception\PermissionDeniedException;
use Tobyz\JsonApiServer\Context;

/** @extends AbstractDatabaseResource<Block> */
class BlockResource extends AbstractDatabaseResource
{
    public function __construct(
        private readonly AnonymousAuthors $authors,
        private readonly AnonymousLabels $labels,
        private readonly TranslatorInterface $translator
    ) {
    }

    public function type(): string
    {
        return 'anonymous-blocks';
    }

    public function model(): string
    {
        return Block::class;
    }

    // Blocking through two posts makes two blocks, even for the same person. Saying
    // that they're already blocked would say that one person wrote both.
    public function newModel(Context $context): object
    {
        $postId = (int) ($context->body()['data']['relationships']['post']['data']['id'] ?? null);

        return Block::query()->where('post_id', $postId)->first() ?? new Block();
    }

    public function endpoints(): array
    {
        return [
            Endpoint\Create::make()
                ->authenticated()
                ->can('datlechin-anonymous.block')
                ->defaultInclude(['post']),
            Endpoint\Index::make()
                ->authenticated()
                ->can('datlechin-anonymous.block')
                ->defaultInclude(['actor', 'post', 'post.discussion'])
                ->eagerLoad(['actor.groups', 'post.discussion.state'])
                ->defaultSort('-createdAt')
                ->paginate(),
            Endpoint\Delete::make()
                ->authenticated()
                ->can('datlechin-anonymous.block'),
        ];
    }

    public function fields(): array
    {
        return [
            Schema\DateTime::make('createdAt'),

            Schema\Relationship\ToOne::make('post')
                ->description('The anonymous post that the block was made from. Its author is never given.')
                ->includable()
                ->requiredOnCreate()
                ->writableOnCreate()
                ->set(function (Block $block, Post $post): void {
                    if (! $this->authors->isAnonymous($post)) {
                        throw new PermissionDeniedException();
                    }

                    if (! $author = $this->authors->authorOf($post)) {
                        throw new ValidationException(['post' => $this->translator->trans('datlechin-anonymous.lib.author_gone')]);
                    }

                    $block->user_id = $author;
                    $block->post()->associate($post);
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
        if (! $model->exists) {
            $model->actor_id = $context->getActor()->id;
            $model->created_at = Carbon::now();
        }

        return $model;
    }

    public function created(object $model, Context $context): ?object
    {
        $this->labels->forget((int) $model->post_id);

        if ($model->wasRecentlyCreated) {
            $this->events->dispatch(new AuthorWasBlocked($model->post, $context->getActor()));
        }

        return $model;
    }

    public function deleted(object $model, Context $context): void
    {
        $this->events->dispatch(new AuthorWasUnblocked($model->post, $context->getActor()));
    }
}
