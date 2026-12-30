<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups\Core;

/** What one check brought: an answer (status, reason, action) or why there is none (error). Never both. */
final class Outcome
{
    public function __construct(
        public readonly ?string $status,
        public readonly ?string $reason = null,
        public readonly ?string $action = null,
        public readonly ?string $error = null
    ) {
    }

    /** No answer; no error either when nothing was to be checked. */
    public static function none(?string $error = null): self
    {
        return new self(null, null, null, $error);
    }
}
