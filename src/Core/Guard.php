<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups\Core;

/**
 * What the forum's events call: stops a sign-up, or marks an account. Nothing here ever throws: an error of the package's
 * own lets the person go on. Whether it is a person's own act is for the caller to know; it asks here for nothing else.
 */
final class Guard
{
    /** @param \Closure|null $typed turns an address as the forum's table holds it into the one that was typed */
    public function __construct(
        private readonly Settings $settings,
        private readonly Checker $checker,
        private readonly Store $store,
        private readonly ?\Closure $typed = null
    ) {
    }

    /** Whether the settings stop this sign-up, asked before the account exists. Checks nothing in the mode "Only mark". */
    public function stops(#[\SensitiveParameter] string $email, #[\SensitiveParameter] ?string $ip): bool
    {
        try {
            return $this->settings->mode() === 'stop'
                && Policy::stops($this->checker->check($email, $ip), $this->settings->stopped(), $this->settings->stopOnRemove());
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** An account came to be: writes the answer beside it. */
    public function signedUp(int $account, #[\SensitiveParameter] string $email, #[\SensitiveParameter] ?string $ip): void
    {
        try {
            if ($this->settings->mode() === 'off') {
                return;
            }
            $outcome = $this->checker->check($email, $ip);
            if ($outcome->status !== null) {
                $this->store->mark($account, $this->owner($account, $email), $outcome, $this->checker->now());
            }
        } catch (\Throwable $e) {
            // The account stays without an answer.
            unset($e);
        }
    }

    /** A person changed their own address. */
    public function changed(int $account, #[\SensitiveParameter] string $email, #[\SensitiveParameter] ?string $ip): void
    {
        try {
            $check = $this->settings->checkChanges();
        } catch (\Throwable $e) {
            return;
        }
        if ($check) {
            $this->signedUp($account, $email, $ip);
        }
    }

    /**
     * Accounts were deleted.
     *
     * @param int[] $accounts
     */
    public function deleted(array $accounts): void
    {
        try {
            $this->store->unmark($accounts);
        } catch (\Throwable $e) {
            // The list shows only accounts that exist.
            unset($e);
        }
    }

    /**
     * The newest answers for the settings page, only those that still belong to the account's address. A full mailbox or a
     * catch-all is known for a day: after that `old` is true.
     *
     * @return array<int, array{username: string, email: string, status: string, action: string, reason: string, checked: int, old: bool}>
     */
    public function answers(bool $all, int $limit = 200): array
    {
        $answers = [];
        foreach ($this->store->marked($all, $limit) as $row) {
            $email = $this->typed === null ? (string) $row['email'] : ($this->typed)((string) $row['email']);
            if (!hash_equals((string) $row['name'], $this->owner((int) $row['account'], $email))) {
                continue;
            }
            $answers[] = [
                'username' => (string) $row['username'],
                'email' => (string) $row['email'],
                'status' => (string) $row['status'],
                'action' => (string) $row['action'],
                'reason' => (string) $row['reason'],
                'checked' => (int) $row['checked'],
                'old' => ($row['status'] === 'catch_all' || $row['reason'] === 'mailbox_full')
                    && (int) $row['checked'] + Checker::KEEP_S <= $this->checker->now(),
            ];
        }
        return $answers;
    }

    /** The name an answer stands under: this account with this address. After another address it is nobody's. */
    private function owner(int $account, #[\SensitiveParameter] string $email): string
    {
        return $this->settings->name('account|' . $account . '|' . Policy::addressKey($email));
    }
}
