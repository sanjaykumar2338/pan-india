<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Notifications\ResetPasswordMail;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordMail($token));
    }

    public function routeNotificationForMail($notification): string
    {
        if ($this->role === 'super_admin' && $notification instanceof ResetPasswordMail) {
            return config('auth.super_admin_reset_email');
        }

        return $this->email;
    }

    public function loginUrl(): string
    {
        return route($this->role === 'agent' ? 'login' : 'admin.login');
    }

    protected $fillable = ['name', 'email', 'mobile', 'password', 'role', 'status', 'permissions'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'permissions' => 'array'];
    }

    protected static function booted(): void
    {
        static::saved(function (self $user) {
            if ($user->isActiveAgent()) {
                $user->wallet()->firstOrCreate([], ['balance_paise' => 0, 'security_hold_paise' => 0]);
            }
        });
    }

    public function profile()
    {
        return $this->hasOne(AgentProfile::class);
    }

    public function documents()
    {
        return $this->hasMany(AgentDocument::class);
    }

    public function wallet()
    {
        return $this->hasOne(Wallet::class);
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === 'super_admin' || $this->isStaff();
    }

    public function isStaff(): bool
    {
        return in_array($this->role, ['operations', 'support_ndr', 'finance', 'kyc_staff'], true);
    }

    public function hasPermission(string $permission): bool
    {
        return $this->role === 'super_admin' || ($this->isStaff() && in_array($permission, $this->permissions ?? [], true));
    }

    public function isActiveAgent(): bool
    {
        return $this->role === 'agent' && $this->status === 'active';
    }
}
