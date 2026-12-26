<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A real mail with "Example" in its subject, sent whatever the reader's own mail settings are. */
class ExampleMail extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Notification $mail) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = $this->mail->toMail($notifiable);

        return $message->subject(trans('diagnostics.example_mail_subject', ['subject' => $message->subject]));
    }
}
