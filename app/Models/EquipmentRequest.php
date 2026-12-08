<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EquipmentRequest extends Model
{
    protected $fillable = [
        'equipment_id',
        'quantity',
        'needed_on',
        'purpose',
        'status',
        'processed_by',
        'processed_at',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }

    protected function casts(): array
    {
        return [
            'needed_on' => 'date',
            'quantity' => 'integer',
            'processed_at' => 'datetime',
        ];
    }
}
