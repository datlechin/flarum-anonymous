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

use Flarum\Locale\TranslatorInterface;
use Flarum\User\User;
use Illuminate\Database\Eloquent\Builder;

class AnonymousUser extends User
{
    public static function numbered(?int $number): self
    {
        $user = new self();
        $user->setAttribute('number', $number);

        return $user;
    }

    public function isGuest(): bool
    {
        return true;
    }

    public function getDisplayNameAttribute(): string
    {
        return resolve(TranslatorInterface::class)->trans('datlechin-anonymous.lib.name', ['number' => $this->getAttribute('number')]);
    }

    // There is no row to load when a queued job asks for this user again.
    public function newQueryForRestoration($ids): Builder
    {
        return (new AnonymousUserBuilder($this->newBaseQueryBuilder()))->setModel($this);
    }
}
