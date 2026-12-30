<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

use Flarum\Database\Migration;
use Illuminate\Database\Schema\Blueprint;

return Migration::createTableIfNotExists('evorg_signups_marks', function (Blueprint $table): void {
    $table->unsignedInteger('account')->primary();
    $table->string('name', 64);
    $table->string('status', 20);
    $table->string('action', 24);
    $table->string('reason', 64);
    $table->unsignedBigInteger('checked')->index();
});
