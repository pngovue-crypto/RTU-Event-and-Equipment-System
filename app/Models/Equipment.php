<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;
use Database\Factories\EquipmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Equipment extends Model
{
    /** @use HasFactory<EquipmentFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'description',
        'category',
        'availability_status',
        'quantity',
        'available_quantity',
        'borrowed_quantity',
        'condition',
        'image_path',
        'is_public',
    ];

    #[Scope]
    protected function publicAvailable(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function requests(): HasMany
    {
        return $this->hasMany(EquipmentRequest::class);
    }

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'quantity' => 'integer',
            'available_quantity' => 'integer',
            'borrowed_quantity' => 'integer',
        ];
    }
}
