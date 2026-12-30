<?php
/** Part of the email-validation.org sign-up check. MIT licence, see LICENSE. */

declare(strict_types=1);

namespace EmailValidationOrg\Signups;

use Flarum\Foundation\ValidationException;
use Flarum\Locale\Translator;
use Flarum\User\Event\Deleted;
use Flarum\User\Event\Registered;
use Flarum\User\Event\Saving;
use Flarum\User\User;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Listens to Flarum's sign-ups. `Saving` tells who makes the account, but comes before Flarum's own rules; the check waits
 * for the moment the account is about to be written, when every rule has let it through. An account that an administrator
 * makes is never sent, nor an address that another login confirmed (Flarum marks it as confirmed for that login's token).
 */
final class SignUps
{
    public function __construct(
        private readonly Forum $forum,
        private readonly Visitor $visitor,
        private readonly Translator $translator
    ) {
    }

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Saving::class, [self::class, 'saving']);
        $events->listen('eloquent.creating: ' . User::class, [self::class, 'creating']);
        $events->listen(Registered::class, [self::class, 'registered']);
        $events->listen(Deleted::class, [self::class, 'deleted']);
    }

    public function saving(Saving $event): void
    {
        $token = $event->data['attributes']['token'] ?? null;
        $confirmedElsewhere = (bool) $event->user->is_email_confirmed && $token !== null && $token !== '';
        if (!$event->user->exists && $event->actor->isGuest() && !$confirmedElsewhere) {
            $this->visitor->signingUp[$event->user] = true;
        }
    }

    public function creating(User $user): void
    {
        if (isset($this->visitor->signingUp[$user]) && $this->forum->guard->stops((string) $user->email, $this->visitor->ip)) {
            throw new ValidationException(['email' => $this->translator->trans('email-validation-signups.api.refused')]);
        }
    }

    public function registered(Registered $event): void
    {
        if (isset($this->visitor->signingUp[$event->user])) {
            unset($this->visitor->signingUp[$event->user]);
            $this->forum->guard->signedUp((int) $event->user->id, (string) $event->user->email, $this->visitor->ip);
        }
    }

    public function deleted(Deleted $event): void
    {
        $this->forum->guard->deleted([(int) $event->user->id]);
    }
}
