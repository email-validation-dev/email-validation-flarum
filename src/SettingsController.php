<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups;

use EmailValidationOrg\Signups\Core\Form;
use EmailValidationOrg\Signups\Core\Settings;
use Flarum\Http\RequestUtil;
use Laminas\Diactoros\Response\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** What the settings page shows and saves, for administrators only. The key comes in here and never goes out. */
final class SettingsController implements RequestHandlerInterface
{
    public function __construct(private readonly Forum $forum)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        RequestUtil::getActor($request)->assertAdmin();

        $refused = $request->getMethod() === 'POST' && !$this->save((array) $request->getParsedBody());
        $settings = $this->forum->settings;

        return new JsonResponse([
            'region' => $settings->region(),
            'mode' => $settings->mode(),
            'stopstatuses' => $settings->stopped(),
            'stoponremove' => $settings->stopOnRemove(),
            'visitorlimit' => $settings->visitorLimit(),
            'daylimit' => $settings->dayLimit(),
            'key' => Settings::keyFromEnvironment() ? 'env' : ($settings->key() === '' ? 'none' : 'saved'),
            'key_refused' => $refused,
            'problem' => $settings->problem(),
            'last' => $this->forum->checker->last(),
            'answers' => $this->forum->guard->answers(($request->getQueryParams()['all'] ?? '') === '1'),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /** False when the new key cannot be one; the rest is saved all the same. */
    private function save(#[\SensitiveParameter] array $sent): bool
    {
        $values = Form::clean($sent);
        // Flarum confirms every changed address by mail before it is used: there is nothing to check.
        unset($values['checkchanges']);
        $this->forum->save($values);
        if (($sent['delete_key'] ?? null) === '1') {
            $this->forum->settings->deleteKey();

            return true;
        }
        $key = is_string($sent['key'] ?? null) ? trim($sent['key']) : '';

        return $key === '' || $this->forum->settings->saveKey($key);
    }
}
