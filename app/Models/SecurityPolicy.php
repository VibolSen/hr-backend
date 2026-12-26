<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Password;

class SecurityPolicy extends Model
{
    protected $fillable = [
        'min_password_length',
        'require_uppercase',
        'require_numbers',
        'require_symbols',
        'password_expiry_days',
        'mfa_enforcement',
        'max_login_attempts',
        'lockout_minutes',
        'session_lifetime_minutes',
    ];

    protected $casts = [
        'require_uppercase' => 'boolean',
        'require_numbers' => 'boolean',
        'require_symbols' => 'boolean',
    ];

    public static function current(): self
    {
        return self::firstOrCreate([], [
            'min_password_length' => 8,
            'require_uppercase' => false,
            'require_numbers' => false,
            'require_symbols' => false,
            'password_expiry_days' => 0,
            'mfa_enforcement' => 'optional',
            'max_login_attempts' => 5,
            'lockout_minutes' => 15,
            'session_lifetime_minutes' => 1440,
        ]);
    }

    public function passwordRule(): Password
    {
        $rule = Password::min(max(6, (int) $this->min_password_length));
        if ($this->require_uppercase) {
            $rule->mixedCase();
        }
        if ($this->require_numbers) {
            $rule->numbers();
        }
        if ($this->require_symbols) {
            $rule->symbols();
        }

        return $rule;
    }

    public function requiresMfaFor(User $user): bool
    {
        if ($this->mfa_enforcement === 'all_users') {
            return true;
        }
        if ($this->mfa_enforcement === 'admins_only') {
            return $user->roles->contains(fn ($r) => in_array($r->slug, ['super_admin', 'hr_admin'], true));
        }

        return false;
    }
}
