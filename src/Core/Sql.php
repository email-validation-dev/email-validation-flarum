<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups\Core;

/** The three things the store needs from the forum's own database connection. Every one throws when the database fails. */
interface Sql
{
    /** Runs a statement that changes rows, and says how many it changed. */
    public function run(#[\SensitiveParameter] string $sql): int;

    /**
     * The rows of a SELECT, by column name.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(#[\SensitiveParameter] string $sql): array;

    /** A text as a quoted SQL literal. */
    public function text(#[\SensitiveParameter] string $value): string;
}
