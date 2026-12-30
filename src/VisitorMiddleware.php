<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Keeps the IP address that Flarum found for a request to its API: an event does not have it. */
final class VisitorMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly Visitor $visitor)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $ip = $request->getAttribute('ipAddress');
        $this->visitor->ip = is_string($ip) ? $ip : null;

        return $handler->handle($request);
    }
}
