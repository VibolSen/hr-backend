<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'locale',
        'timezone',
        'currency',
        'status',
        'mfa_enabled',
        'must_change_password',
        'failed_login_attempts',
        'locked_until',
        'password_changed_at',
        'mfa_secret',
        'mfa_recovery_codes',
        'sso_provider',
        'sso_subject',
        'avatar_path',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'mfa_secret',
        'mfa_recovery_codes',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'mfa_enabled' => 'boolean',
            'must_change_password' => 'boolean',
            'locked_until' => 'datetime',
            'password_changed_at' => 'datetime',
            'mfa_recovery_codes' => 'array',
            'last_login_at' => 'datetime',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot(['department_id', 'location_id'])
            ->withTimestamps();
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function hasRole(string $slug): bool
    {
        return $this->roles->contains('slug', $slug);
    }

    public function permissionSlugs(): array
    {
        if ($this->roles()->where('slug', 'super_admin')->exists()) {
            return Permission::pluck('slug')->all();
        }

        return Permission::whereHas('roles', function ($q) {
            $q->whereIn('roles.id', $this->roles()->pluck('roles.id'));
        })->pluck('slug')->unique()->values()->all();
    }

    public function hasPermission(string $slug): bool
    {
        if ($this->roles()->where('slug', 'super_admin')->exists()) {
            return true;
        }

        return in_array($slug, $this->permissionSlugs(), true);
    }
}
