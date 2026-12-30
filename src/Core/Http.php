<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups\Core;

/** One HTTPS request with PHP's cURL: sent once, no redirect followed, the certificate checked, a short answer only. */
final class Http
{
    /** Milliseconds to open the connection. */
    private const CONNECT_MS = 3000;
    /** Milliseconds this site waits for the whole answer. */
    public const WIRE_MS = 7000;
    /** An answer longer than this is none of ours. */
    private const MAX_BYTES = 65536;

    /**
     * @param string[] $headers whole header lines
     * @return array{int, string, string} the HTTP status, the answer and its X-Request-Id
     */
    public static function send(
        string $method,
        string $url,
        #[\SensitiveParameter] array $headers,
        #[\SensitiveParameter] ?string $body
    ): array {
        if (!function_exists('curl_init')) {
            throw new ApiException('no_curl');
        }
        $text = '';
        $requestId = '';
        $curl = curl_init($url);
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => [...$headers, 'Expect:'],
            CURLOPT_CONNECTTIMEOUT_MS => self::CONNECT_MS,
            CURLOPT_TIMEOUT_MS => self::WIRE_MS,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$requestId): int {
                if (stripos($line, 'x-request-id:') === 0) {
                    $requestId = trim(substr($line, 13));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $part) use (&$text): int {
                $text .= $part;
                return strlen($text) > self::MAX_BYTES ? 0 : strlen($part);
            },
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($curl, $options);
        curl_exec($curl);
        $error = curl_errno($curl);
        if ($error !== 0) {
            // cURL's own text can name the request: only the kind of failure goes on.
            throw new ApiException($error === 28 ? 'timeout' : ($error === 23 ? 'unexpected_response' : 'connection_error'));
        }
        return [(int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), $text, $requestId];
    }
}
