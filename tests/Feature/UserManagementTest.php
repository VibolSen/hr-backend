<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_full_user_crud_and_self_protection(): void
    {
        $admin = User::factory()->create();
        $superRole = Role::create(['name' => 'Super Admin', 'slug' => 'super_admin']);
        $empRole = Role::create(['name' => 'Employee', 'slug' => 'employee']);
        $admin->roles()->attach($superRole->id);

        // Non-admin blocked (403)
        $standard = User::factory()->create();
        Sanctum::actingAs($standard);
        $this->postJson('/api/v1/rbac/users', [
            'name' => 'Blocked',
            'email' => 'blocked@hrm.local',
            'password' => 'Secret123!',
        ])->assertStatus(403);

        Sanctum::actingAs($admin);

        // Create user
        $created = $this->postJson('/api/v1/rbac/users', [
            'name' => 'Dara Sok',
            'email' => 'dara.sok@hrm.local',
            'password' => 'TempPass123!',
            'locale' => 'km',
            'role_id' => $empRole->id,
        ])->assertStatus(201);

        $userId = $created->json('data.id');
        $targetUser = User::findOrFail($userId);
        $targetUser->createToken('web');

        // Update user, reset password & suspend (revokes tokens)
        $this->putJson("/api/v1/rbac/users/{$userId}", [
            'name' => 'Dara Sok Updated',
            'status' => 'inactive',
            'password' => 'ResetPass123!',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Dara Sok Updated')
            ->assertJsonPath('data.status', 'inactive');

        $this->assertTrue(Hash::check('ResetPass123!', $targetUser->fresh()->password));
        $this->assertEquals(0, $targetUser->tokens()->count());

        // Self-deactivate & self-delete rejected (422)
        $this->putJson("/api/v1/rbac/users/{$admin->id}", ['status' => 'inactive'])->assertStatus(422);
        $this->deleteJson("/api/v1/rbac/users/{$admin->id}")->assertStatus(422);

        // Delete target user
        $this->deleteJson("/api/v1/rbac/users/{$userId}")->assertOk();
        $this->assertDatabaseMissing('users', ['id' => $userId]);
    }

    public function test_admin_quick_reset_password_reset_mfa_and_revoke_sessions(): void
    {
        $admin = User::factory()->create();
        $superRole = Role::create(['name' => 'Super Admin', 'slug' => 'super_admin']);
        $admin->roles()->attach($superRole->id);

        $target = User::factory()->create([
            'mfa_enabled' => true,
            'mfa_secret' => 'TESTSECRET',
        ]);
        $target->createToken('device-1');
        $target->createToken('device-2');

        Sanctum::actingAs($admin);

        // Quick reset password + force change + revoke sessions
        $this->postJson("/api/v1/rbac/users/{$target->id}/reset-password", [
            'password' => 'AdminReset99!',
            'revoke_sessions' => true,
            'must_change_password' => true,
        ])->assertOk()->assertJsonPath('revoked_sessions', 2);

        $target->refresh();
        $this->assertTrue(Hash::check('AdminReset99!', $target->password));
        $this->assertTrue($target->must_change_password);
        $this->assertEquals(0, $target->tokens()->count());

        // Reset MFA
        $this->postJson("/api/v1/rbac/users/{$target->id}/reset-mfa")->assertOk();
        $this->assertFalse($target->fresh()->mfa_enabled);

        // Revoke sessions endpoint
        $target->createToken('device-3');
        $this->postJson("/api/v1/rbac/users/{$target->id}/revoke-sessions")
            ->assertOk()
            ->assertJsonPath('revoked_count', 1);
    }
}
