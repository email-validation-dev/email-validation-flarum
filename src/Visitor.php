<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups;

/** What one request tells: the visitor's IP address, and the accounts that people are making for themselves. */
final class Visitor
{
    public ?string $ip = null;

    /** @var \WeakMap<object, true> */
    public readonly \WeakMap $signingUp;

    public function __construct()
    {
        $this->signingUp = new \WeakMap();
    }
}
