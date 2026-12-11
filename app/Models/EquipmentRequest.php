<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EquipmentRequest extends Model
{
    public const REJECTION_REASONS = [
        'Equipment unavailable',
        'Schedule conflict',
        'Incomplete request details',
        'Purpose not approved',
        'Other',
    ];

    protected $fillable = [
        'equipment_id',
        'quantity',
        'needed_on',
        'purpose',
        'request_type',
        'event_name',
        'venue',
        'starts_at',
        'ends_at',
        'expected_return_at',
        'pickup_deadline_at',
        'picked_up_at',
        'return_requested_at',
        'return_note',
        'return_reported_at',
        'return_report_reason',
        'penalty_department',
        'suspension_ends_at',
        'penalty_fee_amount',
        'penalty_fee_paid_at',
        'overdue_reminded_at',
        'overdue_schedule_adjusted_at',
        'schedule_adjustment_note',
        'status',
        'processed_by',
        'processed_at',
        'violation_at',
        'violation_reason',
        'rejection_reason',
        'rejection_note',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    public function extensions(): HasMany
    {
        return $this->hasMany(EquipmentRequestExtension::class);
    }

    public function latestExtension(): HasOne
    {
        return $this->hasOne(EquipmentRequestExtension::class)->latestOfMany();
    }

    public function issueReports(): HasMany
    {
        return $this->hasMany(EquipmentIssueReport::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(EquipmentReturn::class);
    }

    public function latestReturn(): HasOne
    {
        return $this->hasOne(EquipmentReturn::class)->latestOfMany();
    }

    public function isOverdue(): bool
    {
        return in_array($this->status, ['borrowed', 'return_pending'], true)
            && $this->expected_return_at !== null
            && $this->expected_return_at->isPast();
    }

    protected function casts(): array
    {
        return [
            'needed_on' => 'date',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'expected_return_at' => 'datetime',
            'pickup_deadline_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'return_requested_at' => 'datetime',
            'return_reported_at' => 'datetime',
            'suspension_ends_at' => 'datetime',
            'penalty_fee_amount' => 'decimal:2',
            'penalty_fee_paid_at' => 'datetime',
            'overdue_reminded_at' => 'datetime',
            'overdue_schedule_adjusted_at' => 'datetime',
            'quantity' => 'integer',
            'processed_at' => 'datetime',
            'violation_at' => 'datetime',
        ];
    }
}
