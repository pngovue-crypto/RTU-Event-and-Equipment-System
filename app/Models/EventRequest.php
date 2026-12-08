<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class EventRequest extends Model
{
    protected $fillable = [
        'title',
        'description',
        'category',
        'department',
        'venue',
        'starts_at',
        'ends_at',
        'expected_participants',
        'equipment_requirements',
        'requester_remarks',
        'supporting_files',
        'status',
        'remarks',
        'processed_by',
        'processed_at',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function processor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    public function event(): HasOne
    {
        return $this->hasOne(Event::class);
    }

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'expected_participants' => 'integer',
            'equipment_requirements' => 'array',
            'supporting_files' => 'array',
            'processed_at' => 'datetime',
        ];
    }
}
