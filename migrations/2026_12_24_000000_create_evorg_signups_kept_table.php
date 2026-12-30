<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTableIfNotExists('evorg_signups_kept', function (Blueprint $table): void {
    $table->string('name', 64)->primary();
    $table->text('value');
    $table->unsignedInteger('hits')->default(0);
    $table->unsignedBigInteger('expires')->default(0)->index();
});
