<?php

namespace App\Models;

use App\Enums\RoleSlug;
use App\Services\EmailVerificationCodeService;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['company_id', 'branch_id', 'name', 'email', 'password', 'role_id', 'is_active', 'failed_login_attempts', 'locked_until', 'mfa_enabled', 'must_change_password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const LOCKOUT_ATTEMPTS = 5;

    public const LOCKOUT_MINUTES = 30;

    protected $attributes = [
        'must_change_password' => false,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'mfa_enabled' => 'boolean',
            'must_change_password' => 'boolean',
            'locked_until' => 'datetime',
            'failed_login_attempts' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function passwordHistories(): HasMany
    {
        return $this->hasMany(PasswordHistory::class);
    }

    public function mfaBackupCodes(): HasMany
    {
        return $this->hasMany(MfaBackupCode::class);
    }

    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    public function hasRole(RoleSlug|string $role): bool
    {
        $slug = $role instanceof RoleSlug ? $role->value : $role;

        return $this->role?->slug === $slug;
    }

    public function isPlatformAdmin(): bool
    {
        return $this->company_id === null && $this->hasRole(RoleSlug::SystemAdministrator);
    }

    public function isShopOwner(): bool
    {
        return $this->company_id !== null && $this->hasRole(RoleSlug::ShopOwner);
    }

    public function isShopAssistant(): bool
    {
        return $this->company_id !== null && $this->hasRole(RoleSlug::ShopAssistant);
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isPlatformAdmin() || $this->isShopOwner()) {
            return true;
        }

        if ($this->relationLoaded('role') && $this->role?->relationLoaded('permissions')) {
            return $this->role->permissions->contains('name', $permission);
        }

        return $this->role()
            ->whereHas('permissions', fn ($query) => $query->where('name', $permission))
            ->exists();
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function registerFailedLogin(): void
    {
        $attempts = $this->failed_login_attempts + 1;
        $attributes = ['failed_login_attempts' => $attempts];

        if ($attempts >= self::LOCKOUT_ATTEMPTS) {
            $attributes['locked_until'] = now()->addMinutes(self::LOCKOUT_MINUTES);
            $attributes['failed_login_attempts'] = 0;
        }

        $this->forceFill($attributes)->save();
    }

    public function clearLoginFailures(): void
    {
        $this->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();
    }

    public function sendEmailVerificationNotification(): void
    {
        app(EmailVerificationCodeService::class)->issue($this);
    }
}
