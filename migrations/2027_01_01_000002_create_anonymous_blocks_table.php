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

return Migration::createTable('anonymous_blocks', function (Blueprint $table): void {
    $table->increments('id');
    $table->unsignedInteger('user_id');
    $table->unsignedInteger('post_id')->nullable()->unique();
    $table->unsignedInteger('actor_id')->nullable();
    $table->dateTime('created_at');

    $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
    $table->foreign('post_id')->references('id')->on('posts')->nullOnDelete();
    $table->foreign('actor_id')->references('id')->on('users')->nullOnDelete();
});
