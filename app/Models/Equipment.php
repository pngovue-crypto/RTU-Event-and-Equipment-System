<?php

namespace App\Models;

use Database\Factories\EquipmentFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        'maintenance_quantity',
        'condition',
        'image_path',
        'is_public',
        'voided_at',
        'voided_by',
        'void_reason',
        'void_previous_availability_status',
        'void_previous_is_public',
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

    public function returns(): HasMany
    {
        return $this->hasMany(EquipmentReturn::class);
    }

    public function conditionReports(): HasMany
    {
        return $this->hasMany(EquipmentConditionReport::class);
    }

    public function favoritedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'equipment_favorites')->withTimestamps();
    }

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'voided_at' => 'datetime',
            'void_previous_is_public' => 'boolean',
            'quantity' => 'integer',
            'available_quantity' => 'integer',
            'borrowed_quantity' => 'integer',
            'maintenance_quantity' => 'integer',
        ];
    }
}
