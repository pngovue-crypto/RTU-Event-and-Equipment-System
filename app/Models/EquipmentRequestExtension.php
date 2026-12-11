<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EquipmentRequestExtension extends Model
{
    protected $fillable = [
        'equipment_request_id',
        'processed_by',
        'previous_expected_return_at',
        'expected_return_at',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'previous_expected_return_at' => 'datetime',
            'expected_return_at' => 'datetime',
        ];
    }

    public function equipmentRequest(): BelongsTo
    {
        return $this->belongsTo(EquipmentRequest::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
