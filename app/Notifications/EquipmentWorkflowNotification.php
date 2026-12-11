<?php

namespace App\Notifications;

use App\Support\NotificationDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EquipmentWorkflowNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<string, int|string|null>  $data
     */
    public function __construct(
        private readonly string $title,
        private readonly string $message,
        private readonly ?string $url = null,
        private readonly array $data = [],
    ) {}

    public function via(object $notifiable): array
    {
        $type = $this->data['type'] ?? null;
        $category = match ($type) {
            'equipment_request' => 'pending_reservation_alerts',
            'equipment_overdue_reminder', 'equipment_return_violation' => 'overdue_equipment_alerts',
            'equipment_added' => 'equipment_availability_alerts',
            'equipment_return_accepted', 'equipment_return_report' => 'equipment_return_reminders',
            default => 'equipment_reservation_updates',
        };
        $channels = $type === 'equipment_return_report' && filled($notifiable->email)
            ? ['database', 'mail']
            : ['database'];

        return app(NotificationDelivery::class)->channels($notifiable, $category, $channels);
    }

    /**
     * @return array<string, int|string|null>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            ...$this->data,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->title)
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->message)
            ->action('View equipment requests', $this->url ?? route('department.equipment'));
    }
}
