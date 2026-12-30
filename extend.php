<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

use EmailValidationOrg\Signups\Provider;
use EmailValidationOrg\Signups\SettingsController;
use EmailValidationOrg\Signups\SignUps;
use EmailValidationOrg\Signups\TestController;
use EmailValidationOrg\Signups\VisitorMiddleware;
use Flarum\Extend;

return [
    (new Extend\ServiceProvider())->register(Provider::class),
    (new Extend\Event())->subscribe(SignUps::class),
    (new Extend\Middleware('api'))->add(VisitorMiddleware::class),
    (new Extend\Routes('api'))
        ->get('/email-validation-signups', 'email-validation-signups.show', SettingsController::class)
        ->post('/email-validation-signups', 'email-validation-signups.save', SettingsController::class)
        ->post('/email-validation-signups/test', 'email-validation-signups.test', TestController::class),
    (new Extend\Frontend('admin'))->js(__DIR__ . '/js/admin.js'),
    new Extend\Locales(__DIR__ . '/locale'),
];
