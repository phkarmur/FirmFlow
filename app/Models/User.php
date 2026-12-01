<?php

namespace App\Models;

use App\Enums\UserRole;
use Illuminate\Auth\Authenticatable;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\Access\Authorizable as AuthorizableContract;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\Access\Authorizable;
use Illuminate\Notifications\Notifiable;

final class User extends BaseModel implements AuthenticatableContract, AuthorizableContract, CanResetPasswordContract
{
    use Authenticatable, Authorizable, CanResetPassword, Notifiable;

    protected $table = 'accounts_user';

    protected $hidden = ['password'];

    protected $fillable = [
        'email', 'phone', 'full_name', 'designation', 'system_role', 'is_active',
        'can_create_tasks', 'hourly_cost', 'joined_on', 'left_on',
    ];

    protected function casts(): array
    {
        return [
            'system_role' => UserRole::class,
            'is_active' => 'boolean',
            'is_superuser' => 'boolean',
            'is_staff' => 'boolean',
            'can_create_tasks' => 'boolean',
            'hourly_cost' => 'decimal:2',
            'must_change_password' => 'boolean',
            'last_login' => 'datetime',
            'joined_on' => 'date',
            'left_on' => 'date',
        ];
    }

    public function getRememberTokenName(): ?string
    {
        return null;
    }

    public function firm(): BelongsTo
    {
        return $this->belongsTo(Firm::class);
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'accounts_userbranch')
            ->using(UserBranch::class)->withPivot(['id', 'is_default'])->withTimestamps();
    }

    public function notificationPreference(): HasOne
    {
        return $this->hasOne(NotificationPreference::class);
    }

    public function scopeWithEmail(Builder $query, string $email): Builder
    {
        // Imported Django accounts may predate lower-case normalization.
        return $query->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])
            ->orderBy('id');
    }

    public function isSuperadmin(): bool
    {
        return $this->is_superuser || $this->system_role === UserRole::Superadmin;
    }

    public function isAdmin(): bool
    {
        return $this->isSuperadmin() || $this->system_role === UserRole::Admin;
    }

    public function mayCreateTasks(): bool
    {
        return $this->isAdmin() || ($this->can_create_tasks ?? (bool) $this->firm?->staff_can_create_task);
    }
}
