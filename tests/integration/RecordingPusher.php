<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Tests\integration;

use Pusher\Pusher;

class RecordingPusher extends Pusher
{
    /** @var array<int, array{to: string, body: string}> */
    public array $pushed = [];

    /** @param int[] $connected */
    public function __construct(private readonly array $connected)
    {
    }

    public function trigger($channels, string $event, $data, array $params = [], bool $already_encoded = false): object
    {
        $this->pushed[] = ['to' => implode(',', (array) $channels), 'body' => "$event ".json_encode($data)];

        return (object) [];
    }

    public function triggerBatch(array $batch = [], bool $already_encoded = false): object
    {
        foreach ($batch as $push) {
            $this->trigger($push['channel'], $push['name'], $push['data']);
        }

        return (object) [];
    }

    public function getChannels(array $params = []): object
    {
        $names = array_map(fn (int $id): string => "private-user=$id", $this->connected);

        return (object) ['channels' => array_fill_keys($names, (object) ['subscription_count' => 1])];
    }
}
