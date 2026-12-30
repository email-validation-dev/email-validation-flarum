<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups\Core;

/** What the API's answers mean here: which addresses are sent, the name an answer is kept under, what may be stopped. */
final class Policy
{
    /** The API's statuses. */
    public const STATUSES = ['valid', 'invalid', 'catch_all', 'unknown', 'disposable'];
    /** What an answer says to do with the address. */
    public const ACTIONS = ['send', 'send_with_caution', 'remove', 'retry_later'];
    /** The statuses a sign-up may be stopped for. Never `valid`, and never `unknown`: that is no answer. */
    public const STOPPABLE = ['invalid', 'disposable', 'catch_all'];
    /** What is stopped while the setting was never saved. */
    public const DEFAULT_STOPPED = ['invalid', 'disposable'];
    /** Reasons of an `unknown` that are our side's: a check that was not made. */
    public const OUR_SIDE_REASONS = ['timeout', 'internal_error'];
    /** The domains that belong to nobody (RFC 2606 and 6761): stand-ins for a missing address. */
    private const NOBODYS = '/(\A|\.)(example\.(com|net|org)|example|invalid|test|localhost)\z/i';

    /**
     * Whether an answer stops a sign-up.
     *
     * @param string[] $stopped the statuses to stop
     */
    public static function stops(Outcome $outcome, array $stopped, bool $stopOnRemove): bool
    {
        if ($outcome->status === null || $outcome->status === 'unknown') {
            return false;
        }
        return in_array($outcome->status, $stopped, true) || ($stopOnRemove && $outcome->action === 'remove');
    }

    /** Whether a trimmed text has the shape of an address and is no stand-in: only those are sent. */
    public static function sendable(#[\SensitiveParameter] string $email): bool
    {
        $at = strrpos($email, '@');
        if (!$at || strlen($email) > 254 || preg_match('/[\x00-\x20\x7f]/', $email) === 1) {
            return false;
        }
        $domain = substr($email, $at + 1);
        return preg_match('/\A[^.]+(\.[^.]+)+\z/', $domain) === 1 && preg_match(self::NOBODYS, $domain) !== 1;
    }

    /**
     * The name an address is kept and compared under: trimmed, before the last @ only A to Z in lower case, the domain
     * in lower case (but for characters from U+0530 on). A domain with a final sigma, or not in NFC, stays as typed,
     * with a space after it. Two different addresses never share a name.
     */
    public static function addressKey(#[\SensitiveParameter] string $email): string
    {
        $text = trim($email);
        $at = strrpos($text, '@');
        $at = $at === false ? 0 : $at + 1;
        $name = strtr(substr($text, 0, $at), 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
        $typed = substr($text, $at);
        $domain = preg_replace_callback('/[^\x{0530}-\x{1DFF}\x{1F00}-\x{10FFFF}]+/u', function (array $typed): string {
            return mb_strtolower($typed[0], 'UTF-8');
        }, $typed);
        if ($domain === null) {
            // No valid UTF-8.
            return $name . $typed . ' ';
        }
        $loose = class_exists(\Normalizer::class)
            ? !\Normalizer::isNormalized($domain, \Normalizer::FORM_C)
            : preg_match('/\p{M}/u', $domain) === 1;
        $own = $loose || strpos($domain, "\u{03C2}") !== false;
        return $name . ($own ? $typed . ' ' : $domain);
    }

    /**
     * Who an IP address stands for: an IPv4 address itself, an IPv6 address its /64, an IPv4 address written as IPv6 the
     * IPv4 address. Anything else is one shared visitor.
     */
    public static function visitor(#[\SensitiveParameter] ?string $ip): string
    {
        $packed = is_string($ip) ? @inet_pton($ip) : false;
        if ($packed === false) {
            return 'unknown';
        }
        if (strlen($packed) === 16) {
            if (substr($packed, 0, 12) !== str_repeat("\0", 10) . "\xff\xff") {
                return bin2hex(substr($packed, 0, 8)) . '::/64';
            }
            $packed = substr($packed, 12);
        }
        return (string) inet_ntop($packed);
    }
}
