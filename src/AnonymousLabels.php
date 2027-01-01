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

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

class AnonymousLabels
{
    private const REMEMBERED = 1000;

    /** @var array<int, true> */
    private array $wanted = [];

    /** @var array<int, object{number: int, block_id: int|null}|null> */
    private array $rows = [];

    /** @var array<int, array<int, true>> */
    private array $wantedInDiscussions = [];

    /** @var array<string, int|null> */
    private array $inDiscussions = [];

    public function __construct(private readonly ConnectionInterface $db)
    {
    }

    /**
     * The serializer resolves closures last, so one query covers every post on the page.
     *
     * @return Closure(): ?int
     */
    public function defer(int $postId): Closure
    {
        $this->wanted[$postId] = true;

        return fn (): ?int => $this->get($postId);
    }

    /** @return Closure(): ?int */
    public function deferBlock(int $postId): Closure
    {
        $this->wanted[$postId] = true;

        return fn (): ?int => ($id = $this->row($postId)?->block_id) === null ? null : (int) $id;
    }

    /** @return Closure(): ?int */
    public function deferInDiscussion(int $discussionId, int $postNumber): Closure
    {
        $this->wantedInDiscussions[$discussionId][$postNumber] = true;

        return function () use ($discussionId, $postNumber): ?int {
            $this->loadInDiscussions();

            return $this->inDiscussions["$discussionId:$postNumber"] ?? null;
        };
    }

    public function get(int $postId): ?int
    {
        return ($number = $this->row($postId)?->number) === null ? null : (int) $number;
    }

    public function forget(int $postId): void
    {
        unset($this->rows[$postId]);
    }

    private function loadInDiscussions(): void
    {
        if (! $this->wantedInDiscussions) {
            return;
        }

        $this->inDiscussions = $this->db->table('anonymous_posts')
            ->join('posts', 'posts.id', '=', 'anonymous_posts.post_id')
            ->where(function (Builder $query): void {
                foreach ($this->wantedInDiscussions as $discussionId => $numbers) {
                    $query->orWhere(fn (Builder $query) => $query->where('posts.discussion_id', $discussionId)->whereIn('posts.number', array_keys($numbers)));
                }
            })
            ->get(['posts.discussion_id', 'posts.number as post_number', 'anonymous_posts.number'])
            ->mapWithKeys(fn (object $row): array => ["$row->discussion_id:$row->post_number" => (int) $row->number])
            ->all();

        $this->wantedInDiscussions = [];
    }

    /** @return object{number: int, block_id: int|null}|null */
    private function row(int $postId): ?object
    {
        if (! array_key_exists($postId, $this->rows)) {
            $ids = array_keys($this->wanted + [$postId => true]);
            $this->wanted = [];

            $this->rows = array_replace(
                count($this->rows) > self::REMEMBERED ? [] : $this->rows,
                array_fill_keys($ids, null),
                $this->db->table('anonymous_posts')
                    ->leftJoin('anonymous_blocks', 'anonymous_blocks.post_id', '=', 'anonymous_posts.post_id')
                    ->whereIn('anonymous_posts.post_id', $ids)
                    ->get(['anonymous_posts.post_id', 'anonymous_posts.number', 'anonymous_blocks.id as block_id'])
                    ->keyBy('post_id')
                    ->all()
            );
        }

        return $this->rows[$postId];
    }
}
