<?php

namespace App\Notifications;

use App\Support\NotificationDelivery;
use App\Support\SystemSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EventRequestDecisionNotification extends Notification
{
    public function __construct(
        public int $requestId,
        public string $title,
        public string $department,
        public string $venue,
        public string $startsAt,
        public string $endsAt,
        public string $status,
        public ?string $remarks,
    ) {}

    public function via(object $notifiable): array
    {
        return app(NotificationDelivery::class)->channels($notifiable, 'approval_decisions', ['database', 'mail']);
    }

    public function toDatabase(object $notifiable): array
    {
        $reference = 'EVT-'.str_pad((string) $this->requestId, 3, '0', STR_PAD_LEFT);
        $approved = $this->status === 'approved';

        return [
            'request_id' => $this->requestId,
            'event_id' => $reference,
            'title' => $this->title,
            'department' => $this->department,
            'venue' => $this->venue,
            'starts_at' => $this->startsAt,
            'ends_at' => $this->endsAt,
            'status' => $this->status,
            'message' => $this->customMessage(),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reference = 'EVT-'.str_pad((string) $this->requestId, 3, '0', STR_PAD_LEFT);
        $approved = $this->status === 'approved';
        $customMessage = $this->customMessage();
        $data = [
            'recipientName' => $notifiable->name,
            'reference' => $reference,
            'eventTitle' => $this->title,
            'department' => $this->department,
            'venue' => $this->venue,
            'startsAt' => $this->startsAt,
            'endsAt' => $this->endsAt,
            'statusLabel' => $approved ? 'APPROVED' : 'NOT APPROVED',
            'approved' => $approved,
            'remarks' => $this->remarks,
            'customMessage' => $customMessage,
        ];

        return (new MailMessage)
            ->subject(($approved ? 'Event request approved: ' : 'Event request update: ').$this->title)
            ->view('emails.event-request-decision', $data)
            ->text('emails.event-request-decision-text', $data);
    }

    private function customMessage(): string
    {
        $template = (string) app(SystemSettings::class)->get('notifications.event_approval_template');

        return strtr($template, [
            '{reference}' => 'EVT-'.str_pad((string) $this->requestId, 3, '0', STR_PAD_LEFT),
            '{event}' => $this->title,
            '{status}' => $this->status === 'approved' ? 'approved' : 'not approved',
        ]);
    }
}
