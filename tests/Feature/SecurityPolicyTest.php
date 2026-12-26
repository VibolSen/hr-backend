<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_dynamic_password_policy_lockout_mfa_and_session_lifetime_enforcement(): void
    {
        $admin = User::factory()->create(['password' => Hash::make('AdminPass123!')]);
        $superRole = Role::create(['name' => 'Super Admin', 'slug' => 'super_admin']);
        $admin->roles()->attach($superRole->id);

        $emp = User::factory()->create([
            'email' => 'policy-emp@hrm.local',
            'password' => Hash::make('OldPass123!'),
        ]);

        Sanctum::actingAs($admin);

        // 1. Update org security policy dynamically
        $this->putJson('/api/v1/settings/security-policy', [
            'min_password_length' => 12,
            'require_uppercase' => true,
            'require_numbers' => true,
            'require_symbols' => true,
            'password_expiry_days' => 90,
            'mfa_enforcement' => 'all_users',
            'max_login_attempts' => 2,
            'lockout_minutes' => 15,
            'session_lifetime_minutes' => 30,
        ])->assertOk()->assertJsonPath('data.min_password_length', 12);

        // 2. Weak password rejected dynamically by policy (422)
        $this->postJson('/api/v1/rbac/users', [
            'name' => 'Weak Pwd',
            'email' => 'weak@hrm.local',
            'password' => 'simplepass',
        ])->assertStatus(422);

        // Strong password matching dynamic policy succeeds (201)
        $this->postJson('/api/v1/rbac/users', [
            'name' => 'Strong Pwd',
            'email' => 'strong@hrm.local',
            'password' => 'StrongPass99!',
        ])->assertStatus(201);

        // 3. MFA enforcement dynamically sets mfa_setup_required=true on /auth/me
        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.mfa_setup_required', true);

        // 4. Dynamic login lockout after 2 failed attempts -> 3rd attempt returns 423 Locked even with right password
        $this->postJson('/api/v1/auth/login', ['email' => 'policy-emp@hrm.local', 'password' => 'wrong1'])->assertStatus(401);
        $this->postJson('/api/v1/auth/login', ['email' => 'policy-emp@hrm.local', 'password' => 'wrong2'])->assertStatus(401);
        $this->postJson('/api/v1/auth/login', ['email' => 'policy-emp@hrm.local', 'password' => 'OldPass123!'])->assertStatus(423);

        // 5. Dynamic session lifetime sets expires_at on newly minted Sanctum token
        $login = $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'AdminPass123!'])->assertOk();
        $this->assertNotEmpty($login->json('token'));
        $latestToken = $admin->tokens()->latest('id')->first();
        $this->assertNotNull($latestToken->expires_at);
    }
}
