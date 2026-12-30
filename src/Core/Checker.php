<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups\Core;

/**
 * One check of an address a person typed. A person waits for it: one request, never sent twice, and whatever fails the
 * person goes on, and the settings page says why.
 *
 * An answer is kept for a day, an `unknown` is not. Before a request is sent it is counted: one visitor can cause so many
 * checks in an hour, the whole forum so many in a day (UTC), and an address that is being checked right now is not sent a
 * second time.
 */
final class Checker
{
    /** Seconds an answer is kept. */
    public const KEEP_S = 86400;
    /** Where the last check that was not made is kept. */
    private const LAST = 'private|last';
    /** Seconds an address counts as being checked: longer than a request can take. */
    private const RUNNING_S = 10;
    /** What stands in an answer's place while it is asked for. */
    private const RUNNING = 'running';
    /** Looks at an answer that somebody else is asking for, a quarter of a second apart: as long as Http::WIRE_MS. */
    private const LOOKS = 28;

    /** @var array<string, Outcome> this request's outcomes, the failed ones too */
    private array $memo = [];
    private readonly \Closure $clock;
    private readonly \Closure $pause;

    /**
     * @param \Closure|null $clock the time, for tests
     * @param \Closure|null $pause waits a quarter of a second, for tests
     */
    public function __construct(
        private readonly Settings $settings,
        private readonly Client $client,
        private readonly Store $store,
        ?\Closure $clock = null,
        ?\Closure $pause = null
    ) {
        $this->clock = $clock ?? static fn (): int => time();
        $this->pause = $pause ?? static fn () => usleep(250000);
    }

    /** Checks an address once. Never throws. */
    public function check(#[\SensitiveParameter] string $email, #[\SensitiveParameter] ?string $ip): Outcome
    {
        $email = trim($email);
        if (!Policy::sendable($email)) {
            return Outcome::none();
        }
        $key = Policy::addressKey($email);
        if (!isset($this->memo[$key])) {
            $failure = null;
            try {
                $outcome = $this->ask($email, $key, $ip);
            } catch (ApiException $failure) {
                $outcome = Outcome::none($failure->reason);
            } catch (\Throwable $e) {
                // The database. Nothing is sent while it fails.
                $outcome = Outcome::none('store_failed');
            }
            $this->memo[$key] = $outcome;
            if ($outcome->error !== null) {
                $this->remember($outcome->error, $failure);
            }
        }
        return $this->memo[$key];
    }

    /**
     * The last check that was not made: when, our code, the HTTP status and our request id. Null when there is none.
     *
     * @return array{time: int, code: string, http: int, request_id: ?string}|null
     */
    public function last(): ?array
    {
        $last = json_decode($this->store->get(self::LAST, 0) ?? '', true);
        return is_array($last) ? $last : null;
    }

    public function now(): int
    {
        return ($this->clock)();
    }

    /** The kept answer, or a new one within the limits. */
    private function ask(
        #[\SensitiveParameter] string $email,
        #[\SensitiveParameter] string $key,
        #[\SensitiveParameter] ?string $ip
    ): Outcome {
        $problem = $this->settings->problem();
        if ($problem !== null) {
            return Outcome::none($problem);
        }
        $entry = $this->settings->name('answer|' . $this->settings->host() . '|' . $key);
        $kept = $this->store->get($entry, $this->now());
        if ($kept === null) {
            $this->store->purge($this->now());
            if ($this->store->claim($entry, self::RUNNING, $this->now() + self::RUNNING_S)) {
                return $this->admitted($email, $entry, $ip);
            }
            $kept = self::RUNNING;
        }
        for ($i = 0; $kept === self::RUNNING && $i < self::LOOKS; $i++) {
            ($this->pause)();
            $kept = $this->store->get($entry, $this->now());
        }
        return ($kept === null ? null : self::unpack($kept)) ?? Outcome::none('already_running');
    }

    /** Counts a claimed check, sends it and keeps a definite answer; lets the claim go when there is none. */
    private function admitted(
        #[\SensitiveParameter] string $email,
        string $entry,
        #[\SensitiveParameter] ?string $ip
    ): Outcome {
        $answer = null;
        try {
            $over = $this->over($ip);
            if ($over !== null) {
                return $over;
            }
            $answer = $this->client->validate($email);
        } finally {
            try {
                if ($answer !== null && $answer->status !== 'unknown') {
                    $this->store->put($entry, (string) json_encode([$answer->status, $answer->reason, $answer->action]), $this->now() + self::KEEP_S);
                } else {
                    $this->store->forget($entry);
                }
            } catch (\Throwable $e) {
                // The answer stands. It is only not kept, and the next check of this address waits a moment longer.
                unset($e);
            }
        }
        if ($answer->status === 'unknown' && in_array($answer->reason, Policy::OUR_SIDE_REASONS, true)) {
            // Our side ran out of time: no answer about the address.
            return Outcome::none($answer->reason);
        }
        return $answer;
    }

    /** Counts one check: null when it may be sent. A limit is said once when it is reached, not for everybody after that. */
    private function over(#[\SensitiveParameter] ?string $ip): ?Outcome
    {
        $hour = intdiv($this->now(), 3600);
        $day = intdiv($this->now(), 86400);
        // The visitor first: somebody past their own limit must not use up the forum's.
        $counts = [
            'visitor_limit' => [$this->settings->visitorLimit(), 'visitor|' . Policy::visitor($ip) . '|' . $hour, ($hour + 1) * 3600],
            'day_limit' => [$this->settings->dayLimit(), 'day|' . $day, ($day + 1) * 86400],
        ];
        foreach ($counts as $error => [$limit, $what, $until]) {
            $hit = $limit === 0 ? 0 : $this->store->hit($this->settings->name($what), $limit, $until);
            if ($hit !== 0) {
                return Outcome::none($hit === 1 ? $error : null);
            }
        }
        return null;
    }

    /** Keeps why a check was not made: one row, never an address or the key. */
    private function remember(string $code, ?ApiException $failure): void
    {
        try {
            $this->store->put(self::LAST, (string) json_encode([
                'time' => $this->now(),
                'code' => $code,
                'http' => $failure === null ? 0 : $failure->http,
                'request_id' => $failure?->requestId,
            ]), 0);
        } catch (\Throwable $e) {
            // Nothing can be written: the person goes on all the same.
            unset($e);
        }
    }

    private static function unpack(string $kept): ?Outcome
    {
        $answer = json_decode($kept, true);
        if (!is_array($answer) || !in_array($answer[0] ?? null, Policy::STATUSES, true)) {
            return null;
        }
        return new Outcome($answer[0], $answer[1] ?? null, $answer[2] ?? null);
    }
}
