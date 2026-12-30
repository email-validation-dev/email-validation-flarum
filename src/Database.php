<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups;

use EmailValidationOrg\Signups\Core\Sql;
use Illuminate\Database\ConnectionInterface;

/** The store's statements through Flarum's own connection. An error never carries the statement on: it can hold the key. */
final class Database implements Sql
{
    public function __construct(private readonly ConnectionInterface $connection)
    {
    }

    public function run(#[\SensitiveParameter] string $sql): int
    {
        return $this->guarded(fn (): int => $this->connection->affectingStatement($sql));
    }

    public function rows(#[\SensitiveParameter] string $sql): array
    {
        return $this->guarded(fn (): array => array_map(static fn ($row): array => (array) $row, $this->connection->select($sql)));
    }

    public function text(#[\SensitiveParameter] string $value): string
    {
        return $this->guarded(fn (): string => (string) $this->connection->getPdo()->quote($value));
    }

    private function guarded(\Closure $ask): mixed
    {
        try {
            return $ask();
        } catch (\Throwable $e) {
            throw new \RuntimeException('email-validation.org: a query failed');
        }
    }
}
