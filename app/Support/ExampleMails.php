<?php

namespace App\Support;

use App\Notifications\EventStatusChanged;
use App\Notifications\FeedbackReceived;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Notification;

/** Every mail the app sends, filled with made-up details, for the diagnostics page. */
class ExampleMails
{
    public const PASSWORD_RESET = 'password_reset';

    public const FEEDBACK = 'feedback';

    /** @return array<int, string> */
    public static function keys(): array
    {
        return [
            EventStatusChanged::PAUSED,
            EventStatusChanged::RESUMED,
            EventStatusChanged::ENDED,
            EventStatusChanged::REOPENED,
            EventStatusChanged::CANCELLED,
            EventStatusChanged::RESTORED,
            self::PASSWORD_RESET,
            self::FEEDBACK,
        ];
    }

    public static function make(string $key): Notification
    {
        if ($key === self::PASSWORD_RESET) {
            return new ResetPassword('example');
        }

        if ($key === self::FEEDBACK) {
            return new FeedbackReceived('idea', trans('diagnostics.example_mail_feedback_text'), 'Zezima');
        }

        return new EventStatusChanged(
            change: $key,
            eventTitle: trans('diagnostics.example_mail_event'),
            url: $key === EventStatusChanged::CANCELLED ? null : route('events.index'),
            reason: $key === EventStatusChanged::PAUSED ? trans('diagnostics.example_mail_reason') : null,
            eventType: 'BINGO',
        );
    }
}
