<?php

namespace App\Notifications;

use App\Models\EquipmentRequest;
use App\Support\NotificationDelivery;
use App\Support\SystemSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class EquipmentRequestDecisionNotification extends Notification
{
    public function __construct(
        public EquipmentRequest $equipmentRequest,
        public string $status,
        public ?string $reason,
        public ?string $note,
        public bool $lateApproval = false,
    ) {}

    public function via(object $notifiable): array
    {
        $channels = filled($notifiable->email) ? ['database', 'mail'] : ['database'];

        return app(NotificationDelivery::class)->channels($notifiable, 'equipment_reservation_updates', $channels);
    }

    public function toDatabase(object $notifiable): array
    {
        $reference = 'BR-'.str_pad((string) $this->equipmentRequest->id, 4, '0', STR_PAD_LEFT);
        $approved = $this->status === 'approved';
        $missed = $this->status === 'missed';

        return [
            'type' => 'equipment_request_decision',
            'equipment_request_id' => $this->equipmentRequest->id,
            'reference' => $reference,
            'equipment' => $this->equipmentRequest->equipment?->name ?? 'Equipment',
            'status' => $this->status,
            'late_approval' => $this->lateApproval,
            'reason' => $this->reason,
            'note' => $this->note,
            'title' => $approved && $this->lateApproval
                ? 'Equipment pickup schedule refreshed'
                : ($approved
                ? 'Equipment request approved'
                : ($missed ? 'Equipment pickup window missed' : 'Equipment request rejected')),
            'message' => $this->customMessage(),
            'url' => route('department.equipment'),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $approved = $this->status === 'approved';
        $missed = $this->status === 'missed';
        $reference = 'BR-'.str_pad((string) $this->equipmentRequest->id, 4, '0', STR_PAD_LEFT);
        $equipmentName = $this->equipmentRequest->equipment?->name ?? 'Equipment';
        $customMessage = $this->customMessage();
        $data = [
            'recipientName' => $notifiable->name,
            'reference' => 'BR-'.str_pad((string) $this->equipmentRequest->id, 4, '0', STR_PAD_LEFT),
            'equipmentName' => $this->equipmentRequest->equipment?->name ?? 'Equipment',
            'quantity' => $this->equipmentRequest->quantity,
            'department' => $notifiable->department ?: 'Department',
            'startsAt' => $this->equipmentRequest->starts_at?->format('M j, Y g:i A') ?? '—',
            'pickupDeadlineAt' => $this->equipmentRequest->pickup_deadline_at?->format('M j, Y g:i A') ?? '—',
            'expectedReturnAt' => $this->equipmentRequest->expected_return_at?->format('M j, Y g:i A') ?? '—',
            'statusLabel' => $approved ? 'APPROVED' : ($missed ? 'MISSED PICKUP' : 'REJECTED'),
            'approved' => $approved,
            'missed' => $missed,
            'lateApproval' => $this->lateApproval,
            'reason' => $this->reason,
            'note' => $this->note,
            'customMessage' => $customMessage,
        ];

        return (new MailMessage)
            ->subject(($approved ? 'Equipment request approved: ' : ($missed ? 'Equipment pickup window missed: ' : 'Equipment request update: ')).$data['equipmentName'])
            ->view('emails.equipment-request-decision', $data)
            ->text('emails.equipment-request-decision-text', $data);
    }

    private function customMessage(): string
    {
        $reference = 'BR-'.str_pad((string) $this->equipmentRequest->id, 4, '0', STR_PAD_LEFT);

        if ($this->status === 'approved' && $this->lateApproval) {
            return "Your request {$reference} was approved after its requested pickup time. Your pickup window now runs from "
                .$this->equipmentRequest->starts_at?->format('M j, Y g:i A').' to '
                .$this->equipmentRequest->pickup_deadline_at?->format('g:i A').', and your return deadline is '
                .$this->equipmentRequest->expected_return_at?->format('M j, Y g:i A')
                .'. If your needs changed, submit a new request.';
        }

        $template = (string) app(SystemSettings::class)->get('notifications.reservation_template');

        return strtr($template, [
            '{reference}' => $reference,
            '{equipment}' => $this->equipmentRequest->equipment?->name ?? 'Equipment',
            '{status}' => $this->status === 'approved' ? 'approved' : ($this->status === 'missed' ? 'missed' : 'rejected'),
            '{starts_at}' => $this->equipmentRequest->starts_at?->format('M j, Y g:i A') ?? '—',
            '{return_at}' => $this->equipmentRequest->expected_return_at?->format('M j, Y g:i A') ?? '—',
        ]);
    }
}
