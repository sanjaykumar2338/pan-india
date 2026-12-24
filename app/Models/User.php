<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Notifications\ResetPasswordMail;
use RuntimeException;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordMail($token));
    }

    public function routeNotificationForMail($notification): string
    {
        $account = $this->notificationAccount();
        $email = $account->notificationEmail();

        if ($account->role === 'super_admin' && $notification instanceof ResetPasswordMail) {
            $recipient = config('auth.super_admin_reset_email');
            if (! is_string($recipient) || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Super Admin reset email is not configured. Set SUPER_ADMIN_RESET_EMAIL and rebuild the configuration cache.');
            }

            return $recipient;
        }

        return $email;
    }

    public function notificationAccount(): self
    {
        $attributes = $this->getAttributes();
        if (array_key_exists('name', $attributes) && array_key_exists('email', $attributes) && array_key_exists('role', $attributes)) {
            return $this;
        }

        $account = $this->exists ? static::query()->find($this->getKey()) : null;
        if (! $account) {
            throw new RuntimeException('Cannot resolve the user account for an email notification.');
        }

        return $account;
    }

    public function notificationEmail(): string
    {
        $email = $this->notificationAccount()->email;
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('The user account has no valid email address for notifications.');
        }

        return $email;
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
