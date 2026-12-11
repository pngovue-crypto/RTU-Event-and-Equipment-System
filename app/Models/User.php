<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'name',
    'email',
    'contact_number',
    'profile_photo_path',
    'address',
    'password',
    'account_id',
    'employee_id',
    'username',
    'role_id',
    'role',
    'status',
    'is_initial_admin',
    'first_name',
    'middle_name',
    'last_name',
    'department',
    'position',
    'user_type',
    'course',
    'year_level',
    'account_status',
    'deactivation_reason',
    'last_login_at',
    'auto_inactive_at',
    'last_activity_at',
    'must_change_password',
    'temp_password_issued_at',
    'registration_eligible',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function equipmentRequests(): HasMany
    {
        return $this->hasMany(EquipmentRequest::class);
    }

    public function favoriteEquipment(): BelongsToMany
    {
        return $this->belongsToMany(Equipment::class, 'equipment_favorites')->withTimestamps();
    }

    public function eventRequests(): HasMany
    {
        return $this->hasMany(EventRequest::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    public function preferences(): HasOne
    {
        return $this->hasOne(UserPreference::class);
    }

    public function profilePhotoUrl(): ?string
    {
        return $this->profile_photo_path === null
            ? null
            : Storage::disk('public')->url($this->profile_photo_path);
    }

    public function assignedRole(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    public function hasRole(string ...$slugs): bool
    {
        if ($this->assignedRole()->whereIn('slug', $slugs)->exists()) {
            return true;
        }

        $legacyRole = match ($this->role) {
            'super_admin', 'admin' => 'admin',
            'staff' => 'staff',
            'department_user' => 'department_user',
            default => null,
        };

        return $legacyRole !== null && in_array($legacyRole, $slugs, true);
    }

    public function hasPermission(string $slug): bool
    {
        return $this->assignedRole()
            ->whereHas('permissions', fn ($query) => $query->where('slug', $slug))
            ->exists();
    }

    public function isInitialAdmin(): bool
    {
        return (bool) $this->is_initial_admin;
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === 'super_admin' || $this->hasRole('admin');
    }

    public function isAdmin(): bool
    {
        return $this->hasRole('admin');
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['super_admin', 'admin', 'staff'], true);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'last_login_at' => 'datetime',
            'auto_inactive_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'temp_password_issued_at' => 'datetime',
            'must_change_password' => 'boolean',
            'registration_eligible' => 'boolean',
            'is_initial_admin' => 'boolean',
        ];
    }
}
