<?php

namespace App\Services;

use App\Models\Feedback;
use App\Models\User;
use App\Notifications\FeedbackReceived;
use App\Support\NotificationCategory;
use App\Support\PushMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Tells every admin about a submission, by mail and by push. */
class FeedbackNotifier
{
    public function __construct(private readonly PushNotifier $push) {}

    public function received(Feedback $feedback): void
    {
        $admins = User::whereHas('roles', fn ($query) => $query->where('name', 'ADMIN'))->get();

        Notification::send(
            $admins->filter(fn (User $admin) => filled($admin->email) && $admin->email_bounced_at === null),
            new FeedbackReceived($feedback->kind, $feedback->message, $feedback->user?->displayName()),
        );

        $this->push->toUsers($admins, new PushMessage(
            title: trans("notifications.push_feedback_{$feedback->kind}_title"),
            body: Str::limit(Str::squish($feedback->message), 120),
            path: '/admin/feedback',
            category: NotificationCategory::FEEDBACK_RECEIVED,
            // Per submission: a second one must not replace the first.
            tag: 'feedback:'.$feedback->id,
        ));
    }
}
