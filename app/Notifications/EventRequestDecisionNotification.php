<?php

namespace App\Notifications;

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
        return ['database', 'mail'];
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
            'message' => $approved
                ? "Your event request {$reference} for {$this->title} was approved by MISO."
                : "Your event request {$reference} for {$this->title} was not approved by MISO.",
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reference = 'EVT-'.str_pad((string) $this->requestId, 3, '0', STR_PAD_LEFT);
        $approved = $this->status === 'approved';

        $message = (new MailMessage)
            ->subject(($approved ? 'Event request approved: ' : 'Event request update: ').$this->title)
            ->greeting('Hello '.$notifiable->name.',');

        if ($approved) {
            return $message
                ->line("Your event request {$reference} has been approved by MISO.")
                ->line("{$this->title} is scheduled for {$this->startsAt} at {$this->venue}.")
                ->line('The approved event is now listed in the university event schedule.');
        }

        $message
            ->line("Your event request {$reference} was not approved by MISO.")
            ->line("Event: {$this->title}")
            ->line("Department: {$this->department}")
            ->line("Venue: {$this->venue}")
            ->line("Schedule: {$this->startsAt} to {$this->endsAt}");

        if (filled($this->remarks)) {
            $message->line('MISO remarks: '.$this->remarks);
        }

        return $message->line('You may update your request details and submit a new request if needed.');
    }
}
