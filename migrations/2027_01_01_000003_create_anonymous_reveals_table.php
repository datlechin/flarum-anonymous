<?php

/*
 * This file is part of datlechin/flarum-anonymous.
 *
 * Copyright (c) 2027 Ngo Quoc Dat.
 *
 * For the full copyright and license information, please view the LICENSE.md
 * file that was distributed with this source code.
 */

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTable('anonymous_reveals', function (Blueprint $table): void {
    $table->increments('id');
    $table->unsignedInteger('post_id')->nullable();
    $table->unsignedInteger('actor_id')->nullable();
    $table->string('reason', 500);
    $table->dateTime('created_at');

    $table->foreign('post_id')->references('id')->on('posts')->nullOnDelete();
    $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
});
