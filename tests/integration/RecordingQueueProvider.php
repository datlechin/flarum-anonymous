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

use Flarum\Foundation\AbstractServiceProvider;

class RecordingQueueProvider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->extend('flarum.queue.connection', fn (): RecordingQueue => new RecordingQueue($this->container));
    }
}
