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

class AnonymousLabels
{
    private const REMEMBERED = 1000;

    /** @var array<int, true> */
    private array $wanted = [];

    /** @var array<int, object{number: int, block_id: int|null}|null> */
    private array $rows = [];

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

    public function get(int $postId): ?int
    {
        return ($number = $this->row($postId)?->number) === null ? null : (int) $number;
    }

    public function forget(int $postId): void
    {
        unset($this->rows[$postId]);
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
