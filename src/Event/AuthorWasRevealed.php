<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

namespace Datlechin\Anonymous\Event;

use Datlechin\Anonymous\Reveal;
use Flarum\User\User;

class AuthorWasRevealed
{
    public function __construct(
        public readonly Reveal $reveal,
        public readonly User $actor
    ) {
    }
}
