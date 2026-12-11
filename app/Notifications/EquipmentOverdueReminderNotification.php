<?php

namespace App\Notifications;

use App\Models\EquipmentRequest;
use App\Models\User;
use App\Support\NotificationDelivery;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EquipmentOverdueReminderNotification extends Notification
{
    public function __construct(private readonly EquipmentRequest $equipmentRequest) {}

    public function via(object $notifiable): array
    {
        $channels = filled($notifiable->email) ? ['database', 'mail'] : ['database'];

        return app(NotificationDelivery::class)->channels($notifiable, 'overdue_equipment_alerts', $channels);
    }

    public function toDatabase(object $notifiable): array
    {
        $reference = 'BR-'.str_pad((string) $this->equipmentRequest->id, 4, '0', STR_PAD_LEFT);
        $equipmentName = $this->equipmentRequest->equipment?->name ?: 'Equipment';
        $dueAt = $this->equipmentRequest->expected_return_at?->format('M j, Y g:i A') ?: '—';
        $url = $this->urlFor($notifiable);

        return [
            'type' => 'equipment_overdue_reminder',
            'equipment_request_id' => $this->equipmentRequest->id,
            'reference' => $reference,
            'equipment' => $equipmentName,
            'department' => $this->equipmentRequest->user?->department ?: 'Department',
            'expected_return_at' => $dueAt,
            'title' => 'Overdue equipment return',
            'message' => $equipmentName.' ('.$reference.') was due '.$dueAt.'. Please return it to MISO as soon as possible.',
            'url' => $url,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $equipmentName = $this->equipmentRequest->equipment?->name ?: 'Equipment';
        $reference = 'BR-'.str_pad((string) $this->equipmentRequest->id, 4, '0', STR_PAD_LEFT);
        $url = $this->urlFor($notifiable);

        return (new MailMessage)
            ->subject('Overdue equipment return reminder: '.$equipmentName)
            ->greeting('Hello '.$notifiable->name.',')
            ->line('The following borrowed equipment is overdue and should be returned to MISO as soon as possible.')
            ->line('Request: '.$reference)
            ->line('Equipment: '.$equipmentName.' ('.$this->equipmentRequest->quantity.' unit(s))')
            ->line('Department: '.($this->equipmentRequest->user?->department ?: 'Department'))
            ->line('Expected return: '.($this->equipmentRequest->expected_return_at?->format('M j, Y g:i A') ?: '—'))
            ->action('View equipment requests', $url)
            ->salutation('EVENTORA · MISO');
    }

    private function urlFor(object $notifiable): string
    {
        return $notifiable instanceof User && $notifiable->hasRole('staff')
            ? route('staff.equipment-requests', ['queue' => 'active', 'status' => 'overdue'])
            : route('department.equipment');
    }
}
