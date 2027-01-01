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

use Illuminate\Contracts\Container\Container;
use Illuminate\Queue\NullQueue;

class RecordingQueue extends NullQueue
{
    /** @var string[] */
    public array $payloads = [];

    public function __construct(Container $container)
    {
        $this->setContainer($container);
        $this->setConnectionName('recording');
    }

    /** @return string[] */
    public function of(string $job): array
    {
        return array_values(array_filter($this->payloads, fn (string $payload): bool => json_decode($payload, true)['displayName'] === $job));
    }

    public function push($job, $data = '', $queue = null)
    {
        $this->payloads[] = $this->createPayload($job, $queue ?? 'default', $data);

        return null;
    }

    /** Runs what is queued, and what that queues, including only jobs named here besides this extension's own and mentions'. */
    public function run(Container $container, string ...$jobs): void
    {
        while ($payload = array_shift($this->payloads)) {
            $name = json_decode($payload, true)['displayName'];

            if (in_array($name, $jobs, true) || str_starts_with($name, 'Datlechin\\') || str_starts_with($name, 'Flarum\\Mentions\\')) {
                $container->call([unserialize(json_decode($payload, true)['data']['command']), 'handle']);
            }
        }
    }

    public function runAll(Container $container): void
    {
        while ($payload = array_shift($this->payloads)) {
            $job = unserialize(json_decode($payload, true)['data']['command']);
            $container->call([$job, method_exists($job, 'handle') ? 'handle' : '__invoke']);
        }
    }
}
