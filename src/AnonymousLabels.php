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

    /** @var array<int, int|null> */
    private array $numbers = [];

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

    public function get(int $postId): ?int
    {
        if (! array_key_exists($postId, $this->numbers)) {
            $ids = array_keys($this->wanted + [$postId => true]);
            $this->wanted = [];

            $this->numbers = array_replace(
                count($this->numbers) > self::REMEMBERED ? [] : $this->numbers,
                array_fill_keys($ids, null),
                $this->db->table('anonymous_posts')->whereIn('post_id', $ids)->pluck('number', 'post_id')->map(intval(...))->all()
            );
        }

        return $this->numbers[$postId];
    }

    public function forget(int $postId): void
    {
        unset($this->numbers[$postId]);
    }
}
