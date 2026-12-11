<?php

namespace App\Notifications;

use App\Support\NotificationDelivery;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EventAnnouncementNotification extends Notification
{
    public function __construct(
        public int $eventId,
        public string $eventTitle,
        public string $department,
        public string $venue,
        public string $startsAt,
        public string $endsAt,
        public string $url,
    ) {}

    public function via(object $notifiable): array
    {
        $channels = blank($notifiable->email) ? ['database'] : ['database', 'mail'];

        return app(NotificationDelivery::class)->channels($notifiable, 'upcoming_event_reminders', $channels);
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'event_announcement',
            'event_id' => $this->eventId,
            'title' => 'Upcoming university event',
            'event_title' => $this->eventTitle,
            'department' => $this->department,
            'venue' => $this->venue,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'message' => "{$this->department} will host {$this->eventTitle} at {$this->venue} on {$this->startsAt}.",
            'url' => $this->url,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Upcoming university event: '.$this->eventTitle)
            ->greeting('Hello '.$notifiable->name.',')
            ->line("{$this->department} will host {$this->eventTitle}.")
            ->line('Venue: '.$this->venue)
            ->line('Starts: '.$this->startsAt)
            ->line('Ends: '.$this->endsAt)
            ->action('View event', $this->url);
    }
}
