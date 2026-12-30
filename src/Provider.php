<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups;

use Flarum\Foundation\AbstractServiceProvider;

/** One of each in a request: the API's middleware and the events share them. */
final class Provider extends AbstractServiceProvider
{
    public function register(): void
    {
        $this->container->singleton(Forum::class);
        $this->container->singleton(Visitor::class);
    }
}
