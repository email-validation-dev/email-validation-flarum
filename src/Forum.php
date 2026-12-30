<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups;

use EmailValidationOrg\Signups\Core\Checker;
use EmailValidationOrg\Signups\Core\Client;
use EmailValidationOrg\Signups\Core\Guard;
use EmailValidationOrg\Signups\Core\Settings;
use EmailValidationOrg\Signups\Core\Store;
use Flarum\Settings\SettingsRepositoryInterface;
use Illuminate\Database\ConnectionInterface;

/** The parts of the package on this forum: Flarum's settings (never the key), its two tables, Flarum's users. */
final class Forum
{
    public const VERSION = '1.0.0';
    /** In front of each setting's name in Flarum's settings. */
    public const PREFIX = 'email-validation-signups.';

    public readonly Settings $settings;
    public readonly Client $client;
    public readonly Checker $checker;
    public readonly Guard $guard;

    public function __construct(
        ConnectionInterface $connection,
        private readonly SettingsRepositoryInterface $saved,
        ?\Closure $send = null,
        ?\Closure $clock = null,
        ?\Closure $pause = null
    ) {
        $prefix = $connection->getTablePrefix();
        $store = new Store(new Database($connection), $prefix . 'evorg_signups_kept', $prefix . 'evorg_signups_marks', [
            'table' => $prefix . 'users',
            'id' => 'id',
            'name' => 'username',
            'email' => 'email',
        ]);
        $this->settings = new Settings(static fn (string $name): mixed => $saved->get(self::PREFIX . $name), $store);
        $this->client = new Client($this->settings, 'email-validation-flarum/' . self::VERSION, $send);
        $this->checker = new Checker($this->settings, $this->client, $store, $clock, $pause);
        $this->guard = new Guard($this->settings, $this->checker, $store);
    }

    /** @param array<string, string> $values settings by their names */
    public function save(array $values): void
    {
        foreach ($values as $name => $value) {
            $this->saved->set(self::PREFIX . $name, $value);
        }
    }
}
