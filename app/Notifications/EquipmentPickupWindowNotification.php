<?php

namespace App\Notifications;

use App\Models\EquipmentRequest;
use App\Support\NotificationDelivery;
use App\Support\SystemSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EquipmentPickupWindowNotification extends Notification
{
    public function __construct(public EquipmentRequest $equipmentRequest) {}

    public function via(object $notifiable): array
    {
        $channels = filled($notifiable->email) ? ['database', 'mail'] : ['database'];

        return app(NotificationDelivery::class)->channels($notifiable, 'equipment_reservation_updates', $channels);
    }

    public function toDatabase(object $notifiable): array
    {
        $reference = 'BR-'.str_pad((string) $this->equipmentRequest->id, 4, '0', STR_PAD_LEFT);
        $pickupDeadline = $this->equipmentRequest->pickup_deadline_at;

        return [
            'type' => 'equipment_pickup_window',
            'equipment_request_id' => $this->equipmentRequest->id,
            'reference' => $reference,
            'equipment' => $this->equipmentRequest->equipment?->name ?? 'Equipment',
            'title' => 'Equipment is ready for pickup',
            'message' => 'Collect '.$this->equipmentRequest->equipment?->name.' from MISO by '.$pickupDeadline?->format('M j, Y g:i A').'. If you miss this one-hour window, submit a new request.',
            'url' => route('department.equipment'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $reference = 'BR-'.str_pad((string) $this->equipmentRequest->id, 4, '0', STR_PAD_LEFT);
        $equipmentName = $this->equipmentRequest->equipment?->name ?? 'Equipment';
        $pickupStart = $this->equipmentRequest->starts_at?->format('M j, Y g:i A') ?? '—';
        $pickupDeadline = $this->equipmentRequest->pickup_deadline_at?->format('M j, Y g:i A') ?? '—';
        $expectedReturn = $this->equipmentRequest->expected_return_at?->format('M j, Y g:i A') ?? '—';
        $template = (string) app(SystemSettings::class)->get('notifications.reservation_template');
        $message = strtr($template, [
            '{reference}' => $reference,
            '{equipment}' => $equipmentName,
            '{status}' => 'ready for pickup',
            '{starts_at}' => $pickupStart,
            '{return_at}' => $expectedReturn,
        ]);

        return (new MailMessage)
            ->subject('Equipment ready for pickup: '.$equipmentName)
            ->greeting('Hello '.$notifiable->name.',')
            ->line($message)
            ->line('Equipment: '.$equipmentName.' · Quantity: '.$this->equipmentRequest->quantity)
            ->line('Pickup starts: '.$pickupStart)
            ->line('Pickup deadline: '.$pickupDeadline)
            ->line('Expected return: '.$expectedReturn)
            ->line('Please collect the equipment within the one-hour pickup window. If you miss it, submit a new request.')
            ->action('View equipment requests', route('department.equipment'));
    }
}
