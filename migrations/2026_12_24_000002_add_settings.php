<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

use Flarum\Database\Migration;

// The settings of a new forum. "Purge" on the extension's page takes them away again.
return Migration::addSettings([
    'email-validation-signups.region' => 'us',
    'email-validation-signups.mode' => 'mark',
    'email-validation-signups.stopstatuses' => 'invalid,disposable',
    'email-validation-signups.stoponremove' => '1',
    'email-validation-signups.visitorlimit' => '10',
    'email-validation-signups.daylimit' => '500',
]);
