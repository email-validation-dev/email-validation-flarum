<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups\Core;

/**
 * The package's two tables: kept answers, counts, the key and the last check that was not made; and the answer beside each
 * account. It needs no lock: a name is claimed by the one insert that succeeds, and a count goes up in one statement that
 * also looks at the limit. An `expires` of 0 is never over.
 */
final class Store
{
    /**
     * @param string $kept the table of kept values, `name` unique
     * @param string $marks the table of answers, `account` unique
     * @param array{table: string, id: string, name: string, email: string} $users the forum's own accounts
     */
    public function __construct(
        private readonly Sql $sql,
        private readonly string $kept,
        private readonly string $marks,
        private readonly array $users
    ) {
    }

    /** What is kept under a name, null when nothing is or its time is over. */
    public function get(string $name, int $now): ?string
    {
        $row = $this->sql->rows('SELECT value, expires FROM ' . $this->kept . ' WHERE name = ' . $this->sql->text($name))[0] ?? null;
        return $row !== null && ((int) $row['expires'] === 0 || (int) $row['expires'] > $now) ? (string) $row['value'] : null;
    }

    /** Takes a name nobody has; false when somebody has it. */
    public function claim(string $name, #[\SensitiveParameter] string $value, int $until): bool
    {
        return $this->insert($this->kept, 'name', ['name' => $name, 'value' => $value, 'hits' => 0, 'expires' => $until]);
    }

    /** Keeps a value in the place of an older one. */
    public function put(string $name, #[\SensitiveParameter] string $value, int $until): void
    {
        $changed = $this->sql->run('UPDATE ' . $this->kept . ' SET value = ' . $this->sql->text($value) . ', expires = ' . $until
            . ' WHERE name = ' . $this->sql->text($name));
        if ($changed === 0) {
            // Not there, or there with the same value: then this changes nothing.
            $this->claim($name, $value, $until);
        }
    }

    public function forget(string $name): void
    {
        $this->sql->run('DELETE FROM ' . $this->kept . ' WHERE name = ' . $this->sql->text($name));
    }

    /** Counts one more: 0 when it is within the limit, 1 for the first one past it, 2 after that. */
    public function hit(string $name, int $limit, int $until): int
    {
        $this->claim($name, '', $until);
        $where = ' WHERE name = ' . $this->sql->text($name) . ' AND hits ';
        $up = 'UPDATE ' . $this->kept . ' SET hits = hits + 1' . $where;
        if ($this->sql->run($up . '< ' . $limit) === 1) {
            return 0;
        }
        return $this->sql->run($up . '= ' . $limit) === 1 ? 1 : 2;
    }

    /** Deletes what is over. */
    public function purge(int $now): void
    {
        $this->sql->run('DELETE FROM ' . $this->kept . ' WHERE expires > 0 AND expires <= ' . $now);
    }

    /** Writes an account's answer in the place of an older one. `$name` says for which address it is. */
    public function mark(int $account, string $name, Outcome $outcome, int $now): void
    {
        $row = [
            'name' => $name,
            'status' => (string) $outcome->status,
            'action' => (string) $outcome->action,
            'reason' => (string) $outcome->reason,
            'checked' => $now,
        ];
        $set = [];
        foreach ($row as $column => $value) {
            $set[] = $column . ' = ' . $this->literal($value);
        }
        $changed = $this->sql->run('UPDATE ' . $this->marks . ' SET ' . implode(', ', $set) . ' WHERE account = ' . $account);
        if ($changed === 0) {
            $this->insert($this->marks, 'account', ['account' => $account] + $row);
        }
    }

    /**
     * Deletes the answers of accounts.
     *
     * @param int[] $accounts
     */
    public function unmark(array $accounts): void
    {
        if ($accounts !== []) {
            $this->sql->run('DELETE FROM ' . $this->marks . ' WHERE account IN (' . implode(', ', array_map('intval', $accounts)) . ')');
        }
    }

    /**
     * The newest answers, each with its account's name and address of today.
     *
     * @return array<int, array<string, mixed>>
     */
    public function marked(bool $all, int $limit): array
    {
        $u = $this->users;
        return $this->sql->rows('SELECT m.account, m.name, m.status, m.action, m.reason, m.checked, u.' . $u['name'] . ' AS username, u.'
            . $u['email'] . ' AS email FROM ' . $this->marks . ' m INNER JOIN ' . $u['table'] . ' u ON u.' . $u['id'] . ' = m.account'
            . ($all ? '' : " WHERE m.action = 'remove' OR m.status IN ('invalid', 'disposable')")
            . ' ORDER BY m.checked DESC LIMIT ' . $limit);
    }

    /**
     * Inserts a row unless its unique value is there. Two at once: the table's unique key lets one in.
     *
     * @param array<string, string|int> $row
     */
    private function insert(string $table, string $unique, #[\SensitiveParameter] array $row): bool
    {
        $values = implode(', ', array_map($this->literal(...), $row));
        try {
            return $this->sql->run('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') SELECT ' . $values
                . ' FROM (SELECT 1 AS one) once WHERE NOT EXISTS (SELECT 1 FROM ' . $table . ' WHERE ' . $unique . ' = '
                . $this->literal($row[$unique]) . ')') === 1;
        } catch (\Throwable $e) {
            // The unique key, or a database that fails: then the next look at the table fails too, and says so.
            return false;
        }
    }

    private function literal(#[\SensitiveParameter] string|int $value): string
    {
        return is_int($value) ? (string) $value : $this->sql->text($value);
    }
}
