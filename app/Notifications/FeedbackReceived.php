<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** The mail an admin gets for a new idea or piece of feedback. */
class FeedbackReceived extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $kind  one of Feedback::KINDS
     * @param  string|null  $sender  null when it was sent without signing in
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $message,
        public readonly ?string $sender = null,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        // Squished because a blank line would end the template's HTML block
        // and let the rest be read as Markdown.
        $message = Str::squish($this->message);

        return (new MailMessage)
            ->subject(trans("notifications.feedback_{$this->kind}_subject"))
            ->greeting(trans('notifications.greeting', ['name' => $notifiable->displayName()]))
            ->line(trans('notifications.feedback_line'))
            ->action(trans('notifications.feedback_action'), route('admin.feedback'))
            ->markdown('mail.notice', [
                'hero' => [
                    'tone' => 'live',
                    'label' => trans("feedback.kind_{$this->kind}"),
                    'title' => $this->sender !== null
                        ? trans('notifications.feedback_title', ['name' => Str::squish($this->sender)])
                        : trans('notifications.feedback_title_anonymous'),
                ],
                'quote' => $message,
                'quoteLabel' => trans('notifications.feedback_quote_label'),
                'preheader' => Str::limit($message, 120),
                'reason' => trans('notifications.feedback_footer'),
            ]);
    }
}
