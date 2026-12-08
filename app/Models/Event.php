<?php

namespace App\Models;

use Database\Factories\EventFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Event extends Model
{
    /** @use HasFactory<EventFactory> */
    use HasFactory;

    protected $fillable = [
        'title',
        'slug',
        'description',
        'category',
        'organizing_department',
        'venue',
        'starts_at',
        'ends_at',
        'image_path',
        'miso_approved',
        'is_published',
        'approved_at',
        'event_request_id',
    ];

    #[Scope]
    protected function publicApproved(Builder $query): Builder
    {
        return $query->where('miso_approved', true)
            ->where('is_published', true);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function eventRequest(): BelongsTo
    {
        return $this->belongsTo(EventRequest::class);
    }

    protected function casts(): array
    {
        return [
            'miso_approved' => 'boolean',
            'is_published' => 'boolean',
            'approved_at' => 'datetime',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
