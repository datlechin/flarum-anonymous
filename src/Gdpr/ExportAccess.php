<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Gdpr;

use Flarum\Gdpr\Events\Exported;
use Flarum\Gdpr\Events\Exporting;
use Flarum\User\User;

// A data type isn't told who asked for the export.
class ExportAccess
{
    private ?int $userId = null;

    public function handle(Exporting|Exported $event): void
    {
        $granted = $event instanceof Exporting
            && ($event->actor->is($event->user) || $event->actor->hasPermission('datlechin-anonymous.reveal'));

        $this->userId = $granted ? $event->user->id : null;
    }

    public function granted(User $user): bool
    {
        return $this->userId === $user->id;
    }
}
