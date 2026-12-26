<?php

namespace App\Services;

use App\Models\User;
use App\Support\NotificationCategory;
use App\Support\PushMessage;
use Illuminate\Support\Facades\Cache;

/** What a delivery report from the mail provider means for the account behind the address. */
class UndeliverableMailService
{
    /** Will not arrive next time either. "blocked" is Brevo refusing an address that bounced before. */
    private const PERMANENT = ['hard_bounce', 'invalid_email', 'blocked'];

    /** A full mailbox or a server that is down: only counts once it keeps happening. */
    private const SOFT_LIMIT = 3;

    private const SOFT_WINDOW_DAYS = 30;

    public function __construct(private readonly PushNotifier $push) {}

    public function report(string $event, string $email): void
    {
        $user = User::whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();

        if ($user === null) {
            return;
        }

        if ($event === 'spam') {
            $user->update(['event_emails' => false]);
        }

        if (in_array($event, self::PERMANENT, true) || ($event === 'soft_bounce' && $this->keepsBouncing($user))) {
            $this->markBounced($user);
        }
    }

    private function keepsBouncing(User $user): bool
    {
        $key = 'soft-bounces:'.sha1($user->id.$user->email);

        Cache::add($key, 0, now()->addDays(self::SOFT_WINDOW_DAYS));

        return Cache::increment($key) >= self::SOFT_LIMIT;
    }

    private function markBounced(User $user): void
    {
        if ($user->email_bounced_at !== null) {
            return;
        }

        $user->update(['email_bounced_at' => now()]);

        $this->push->toUser($user, new PushMessage(
            title: trans('notifications.push_email_bounced_title'),
            body: trans('notifications.push_email_bounced_body'),
            path: '/settings/account',
            category: NotificationCategory::EMAIL_BOUNCED,
            tag: 'email-bounced',
        ));
    }
}
