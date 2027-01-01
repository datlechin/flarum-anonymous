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

return Migration::createTable('anonymous_authors', function (Blueprint $table): void {
    $table->unsignedInteger('post_id')->primary();
    $table->unsignedInteger('user_id')->nullable();
    $table->string('ip_address', 45)->nullable();
    $table->boolean('hid_post')->default(false);
    $table->boolean('hid_discussion')->default(false);
    $table->dateTime('created_at');

    $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
    $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
});
