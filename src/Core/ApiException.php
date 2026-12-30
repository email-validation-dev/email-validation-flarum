<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups\Core;

/** Why a check has no answer: our error code, the HTTP status and our request id. Never an address or the key. */
final class ApiException extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        public readonly int $http = 0,
        public readonly ?string $requestId = null
    ) {
        parent::__construct('email-validation.org: ' . $reason);
    }
}
