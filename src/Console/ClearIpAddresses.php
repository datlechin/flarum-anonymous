<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Console;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;

class ClearIpAddresses extends Command
{
    private const RETENTION_DAYS = 90;

    protected $signature = 'anonymous:clear-ips';
    protected $description = 'Clears the IP addresses of anonymous posts older than '.self::RETENTION_DAYS.' days.';

    public function handle(ConnectionInterface $db): void
    {
        $cleared = $db->table('anonymous_authors')
            ->whereNotNull('ip_address')
            ->where('created_at', '<', Carbon::now()->subDays(self::RETENTION_DAYS))
            ->update(['ip_address' => null]);

        $this->info("Cleared $cleared IP addresses.");
    }
}
