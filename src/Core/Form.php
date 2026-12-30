<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups\Core;

/** The settings page's fields as they are saved. A choice the page does not offer changes nothing. */
final class Form
{
    /**
     * @param array<string, mixed> $sent the form: each setting by its name, `stopstatuses` as a list
     * @return array<string, string> what to save
     */
    public static function clean(array $sent): array
    {
        $save = [];
        foreach (['region' => ['us', 'eu'], 'mode' => ['off', 'mark', 'stop']] as $name => $choices) {
            if (in_array($sent[$name] ?? null, $choices, true)) {
                $save[$name] = $sent[$name];
            }
        }
        $statuses = array_filter(is_array($sent['stopstatuses'] ?? null) ? $sent['stopstatuses'] : [], 'is_string');
        $save['stopstatuses'] = implode(',', array_intersect(Policy::STOPPABLE, $statuses));
        foreach (['stoponremove', 'checkchanges'] as $name) {
            $save[$name] = ($sent[$name] ?? '') === '1' ? '1' : '0';
        }
        foreach (['visitorlimit', 'daylimit'] as $name) {
            $value = is_string($sent[$name] ?? null) ? trim($sent[$name]) : '';
            if (preg_match('/\A\d{1,7}\z/', $value) === 1) {
                $save[$name] = (string) (int) $value;
            }
        }
        return $save;
    }
}
