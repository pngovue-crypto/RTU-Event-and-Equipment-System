<?php

namespace App\Notifications;

use App\Support\NotificationDelivery;
use Illuminate\Notifications\Notification;

class EventRequestSubmittedNotification extends Notification
{
    public function __construct(
        public int $requestId,
        public string $title,
        public string $department,
        public string $venue,
        public string $requester,
        public bool $isReminder = false,
    ) {}

    public function via(object $notifiable): array
    {
        $category = $this->isReminder ? 'event_request_updates' : 'pending_event_alerts';

        return app(NotificationDelivery::class)->channels($notifiable, $category, ['database']);
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'event_request_submitted',
            'request_id' => $this->requestId,
            'title' => $this->title,
            'department' => $this->department,
            'venue' => $this->venue,
            'requester' => $this->requester,
            'is_reminder' => $this->isReminder,
            'message' => $this->isReminder
                ? "{$this->requester} sent a reminder for event request EVT-".str_pad((string) $this->requestId, 3, '0', STR_PAD_LEFT).'.'
                : "{$this->requester} submitted an event request for {$this->department}.",
        ];
    }
}
