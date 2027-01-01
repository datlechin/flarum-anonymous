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

return Migration::createTable('anonymous_posts', function (Blueprint $table): void {
    $table->unsignedInteger('post_id')->primary();
    $table->unsignedInteger('number');

    $table->foreign('post_id')->references('id')->on('posts')->cascadeOnDelete();
});
