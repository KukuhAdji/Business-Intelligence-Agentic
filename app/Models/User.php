<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'phone', 'google_id', 'role', 'password', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public const ROLE_USER = 'user';

    public const ROLE_MANAGER = 'manager';

    public const ROLE_OWNER = 'owner';

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public function isOwner(): bool
    {
        return $this->role === self::ROLE_OWNER;
    }

    public function isManager(): bool
    {
        return $this->role === self::ROLE_MANAGER;
    }

    public function isCustomer(): bool
    {
        return $this->role === self::ROLE_USER;
    }

    public function isInternalStaff(): bool
    {
        return in_array($this->role, [self::ROLE_OWNER, self::ROLE_MANAGER], true);
    }

    public function homeRouteName(): string
    {
        return match ($this->role) {
            self::ROLE_OWNER => 'owner.dashboard',
            self::ROLE_MANAGER => 'manager.dashboard',
            default => 'customer.activity',
        };
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::ROLE_OWNER => 'Pemilik',
            self::ROLE_MANAGER => 'Manager',
            default => 'User Umum',
        };
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(Reservation::class);
    }

    public function partnershipInquiries(): HasMany
    {
        return $this->hasMany(PartnershipInquiry::class);
    }

    public function appNotifications(): HasMany
    {
        return $this->hasMany(AppNotification::class, 'recipient_id');
    }

    public function menuPreferences(): HasMany
    {
        return $this->hasMany(UserMenuPreference::class);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
        ];
    }
}
