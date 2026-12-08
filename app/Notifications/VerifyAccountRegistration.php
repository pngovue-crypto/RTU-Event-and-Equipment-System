<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class VerifyAccountRegistration extends Notification
{
    use Queueable;

    public function __construct(public string $verificationUrl) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Verify your EVENTORA account')
            ->greeting('Hello '.$notifiable->first_name.',')
            ->line('Confirm your email address and create a password to finish setting up your EVENTORA account.')
            ->action('Verify email and set password', $this->verificationUrl)
            ->line('This link expires in 30 minutes. If you did not request this, you can ignore this email.');
    }
}
