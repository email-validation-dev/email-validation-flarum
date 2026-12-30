<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups\Core;

/** The settings, read on the server only. A setting that cannot be read never means "send". */
final class Settings
{
    /** The environment variable that holds the key instead of the forum's database. */
    public const ENV_KEY = 'EMAIL_VALIDATION_ORG_API_KEY';
    /** Our two API hosts by region: the key and an address go to no other. */
    public const HOSTS = [
        'us' => 'https://api.email-validation.org',
        'eu' => 'https://api-eu.email-validation.org',
    ];
    /** What the settings page saves on a new site, by the name of each setting. */
    public const NEW_SITE = [
        'region' => 'us',
        'mode' => 'mark',
        'stopstatuses' => 'invalid,disposable',
        'stoponremove' => '1',
        'checkchanges' => '1',
        'visitorlimit' => '10',
        'daylimit' => '500',
    ];
    /** Where the store keeps the key, and the secret behind the names of kept answers. */
    private const KEY = 'private|key';
    private const SECRET = 'private|secret';

    private ?string $secret = null;

    /** @param \Closure $read a setting by its name; null when it was never saved */
    public function __construct(private readonly \Closure $read, private readonly Store $store)
    {
    }

    /** `off`, `mark` or `stop`. Never saved: `mark`. A word it does not know: `off`. */
    public function mode(): string
    {
        $mode = $this->read('mode');
        if ($mode === null) {
            return 'mark';
        }
        return in_array($mode, ['mark', 'stop'], true) ? $mode : 'off';
    }

    /** The API key, or '' when there is none that can be sent. */
    public function key(): string
    {
        $env = getenv(self::ENV_KEY);
        $key = is_string($env) && trim($env) !== '' ? trim($env) : trim($this->store->get(self::KEY, 0) ?? '');
        return self::usable($key) ? $key : '';
    }

    /** Whether the key comes from the environment: then a saved one is not used. */
    public static function keyFromEnvironment(): bool
    {
        $env = getenv(self::ENV_KEY);
        return is_string($env) && trim($env) !== '';
    }

    /** Saves a key; false when it cannot be one. */
    public function saveKey(#[\SensitiveParameter] string $key): bool
    {
        if (!self::usable(trim($key))) {
            return false;
        }
        $this->store->put(self::KEY, trim($key), 0);
        return true;
    }

    public function deleteKey(): void
    {
        $this->store->forget(self::KEY);
    }

    /**
     * `us` or `eu`, in any case and with spaces around; not set (null) is `us`. Set but blank, another word or no text
     * is '': then nothing is sent. The same rule in all our packages.
     */
    public static function evRegion(mixed $value): string
    {
        if ($value === null) {
            return 'us';
        }
        $named = is_string($value) ? strtolower(trim($value)) : '';
        return in_array($named, ['us', 'eu'], true) ? $named : '';
    }

    /** The chosen region, '' when nothing is to be sent. */
    public function region(): string
    {
        return self::evRegion($this->read('region'));
    }

    /** The API host of the chosen region, '' when nothing is to be sent. */
    public function host(): string
    {
        return self::HOSTS[$this->region()] ?? '';
    }

    /** Why nothing can be sent, or null: `bad_region` or `missing_key`. */
    public function problem(): ?string
    {
        if ($this->host() === '') {
            return 'bad_region';
        }
        return $this->key() === '' ? 'missing_key' : null;
    }

    /**
     * The statuses that stop a sign-up.
     *
     * @return string[]
     */
    public function stopped(): array
    {
        $saved = $this->read('stopstatuses');
        if ($saved === null) {
            return Policy::DEFAULT_STOPPED;
        }
        return array_values(array_intersect(Policy::STOPPABLE, array_map('trim', explode(',', $saved))));
    }

    /** Whether an address the API says to remove is stopped too. Never saved: no. */
    public function stopOnRemove(): bool
    {
        return $this->read('stoponremove') === '1';
    }

    /** Whether an address that a person changes in their own profile is checked. Never saved: no. */
    public function checkChanges(): bool
    {
        return $this->read('checkchanges') === '1';
    }

    /** Checks one visitor can cause in an hour; 0 is no limit. */
    public function visitorLimit(): int
    {
        return $this->limit('visitorlimit');
    }

    /** Checks the whole forum can cause in a day; 0 is no limit. */
    public function dayLimit(): int
    {
        return $this->limit('daylimit');
    }

    /** The name something is kept under: a keyed hash, from which it cannot be read without this site's secret. */
    public function name(#[\SensitiveParameter] string $what): string
    {
        if ($this->secret === null) {
            $this->store->claim(self::SECRET, bin2hex(random_bytes(32)), 0);
            $secret = $this->store->get(self::SECRET, 0);
            if ($secret === null || strlen($secret) < 32) {
                throw new \RuntimeException('email-validation.org: no secret');
            }
            $this->secret = $secret;
        }
        return hash_hmac('sha256', $what, $this->secret);
    }

    private static function usable(#[\SensitiveParameter] string $key): bool
    {
        return preg_match('/\A[\x21-\x7e]{1,512}\z/', $key) === 1;
    }

    /** A limit: a whole number from 0 on; anything else is the one of a new site. */
    private function limit(string $name): int
    {
        $value = trim($this->read($name) ?? '');
        return (int) (preg_match('/\A\d{1,7}\z/', $value) === 1 ? $value : self::NEW_SITE[$name]);
    }

    /** A saved setting as text, null when it was never saved; what is no text or number reads as blank. */
    private function read(string $name): ?string
    {
        $value = ($this->read)($name);
        if ($value === null) {
            return null;
        }
        return is_scalar($value) ? (string) $value : '';
    }
}
