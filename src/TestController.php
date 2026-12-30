<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups;

use EmailValidationOrg\Signups\Core\ApiException;
use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Tests the connection for an administrator: asks for the balance, which is free. No address is sent. */
final class TestController implements RequestHandlerInterface
{
    public function __construct(private readonly Forum $forum)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        try {
            return new JsonResponse(['credits' => $this->forum->client->credits()]);
        } catch (ApiException $e) {
            return new JsonResponse(['error' => $e->reason, 'request_id' => $e->requestId]);
        }
    }
}
