<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups\Core;

/**
 * The calls to our API. The key goes only to our two hosts, in the Authorization header; every call is sent once, as a
 * person waits.
 */
final class Client
{
    /** Seconds our API may take for one check: its shortest. */
    public const CHECK_TIMEOUT_S = 5;
    /** Our error codes; another one reads as `unexpected_response`. */
    public const ERROR_CODES = [
        'invalid_request', 'unauthorized', 'insufficient_credits', 'forbidden', 'forbidden_origin', 'not_found',
        'conflict', 'length_required', 'payload_too_large', 'rate_limited', 'abuse_throttled', 'key_daily_cap',
        'internal_error', 'service_unavailable', 'upstream_capacity',
    ];

    private readonly \Closure $send;

    /**
     * @param string $agent the User-Agent: `email-validation-<platform>/<version>`
     * @param \Closure|null $send sends a request as Http::send() does, for tests
     */
    public function __construct(private readonly Settings $settings, private readonly string $agent, ?\Closure $send = null)
    {
        $this->send = $send ?? Http::send(...);
    }

    /** Checks one address (POST /v1/validate). Only the address is sent. */
    public function validate(#[\SensitiveParameter] string $email): Outcome
    {
        $body = json_encode(
            ['email' => $email, 'timeout' => self::CHECK_TIMEOUT_S],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );
        if ($body === false) {
            // No valid UTF-8.
            throw new ApiException('invalid_request');
        }
        $answer = $this->call('POST', '/v1/validate', $body);
        $status = $answer['status'] ?? null;
        if (!is_string($status)) {
            throw new ApiException('unexpected_response', 200);
        }
        $reason = $answer['reason'] ?? null;
        $action = $answer['action'] ?? null;
        return new Outcome(
            in_array($status, Policy::STATUSES, true) ? $status : 'unknown',
            // A reason in our shape that holds no piece of the key: a broken proxy could quote back what it saw.
            is_string($reason) && preg_match('/\A[a-z_]{1,64}\z/', $reason) === 1
                && !self::sharesKey($reason, $this->settings->key()) ? $reason : null,
            in_array($action, Policy::ACTIONS, true) ? $action : null
        );
    }

    /** The balance (GET /v1/credits): free, no address is sent. */
    public function credits(): int
    {
        $balance = $this->call('GET', '/v1/credits', null)['balance'] ?? null;
        if (!is_int($balance) && !is_float($balance)) {
            throw new ApiException('unexpected_response', 200);
        }
        return (int) $balance;
    }

    /** One request and its answer. */
    private function call(string $method, string $path, #[\SensitiveParameter] ?string $body): array
    {
        $problem = $this->settings->problem();
        if ($problem !== null) {
            throw new ApiException($problem);
        }
        $key = $this->settings->key();
        $headers = ['Accept: application/json', 'Authorization: Bearer ' . $key, 'User-Agent: ' . $this->agent];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        [$http, $text, $requestId] = ($this->send)($method, $this->settings->host() . $path, $headers, $body);
        $answer = json_decode($text, true);
        if ($http >= 200 && $http < 300 && is_array($answer)) {
            return $answer;
        }
        $error = is_array($answer) && is_array($answer['error'] ?? null) ? $answer['error'] : [];
        $code = in_array($error['code'] ?? null, self::ERROR_CODES, true) ? $error['code'] : 'unexpected_response';
        throw new ApiException($code, $http, self::requestId($error['request_id'] ?? null, $key) ?? self::requestId($requestId, $key));
    }

    /** A request id in our shape that holds no piece of the key, else null. */
    private static function requestId(mixed $value, #[\SensitiveParameter] string $key): ?string
    {
        return is_string($value) && preg_match('/\Areq_[A-Za-z0-9]{1,60}\z/', $value) === 1
            && !self::sharesKey($value, $key) ? $value : null;
    }

    /** Whether a text holds 12 or more characters of the key in a row, in any case: such a text is never kept. */
    private static function sharesKey(string $text, #[\SensitiveParameter] string $key): bool
    {
        $text = strtolower($text);
        $key = strtolower($key);
        for ($i = 0; $i + 12 <= strlen($key); $i++) {
            if (str_contains($text, substr($key, $i, 12))) {
                return true;
            }
        }
        return $key !== '' && str_contains($text, $key);
    }
}
