<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetCodeNotification extends Notification
{
    public function __construct(public string $code) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your RTU password reset code')
            ->view(
                ['emails.password-reset-code', 'emails.password-reset-code-text'],
                [
                    'code' => $this->code,
                    'name' => $notifiable->name,
                    'expiresInMinutes' => 10,
                ],
            );
    }
}
