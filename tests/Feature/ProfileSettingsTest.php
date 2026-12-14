<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_update_profile_and_linked_employee_fields(): void
    {
        $user = User::factory()->create(['name' => 'Old Name', 'locale' => 'en']);
        $employee = Employee::create([
            'user_id' => $user->id,
            'employee_code' => 'EMP-900',
            'first_name' => 'Old',
            'last_name' => 'Name',
            'email' => $user->email,
            'job_title' => 'Engineer',
            'hire_date' => '2026-01-01',
        ]);

        Sanctum::actingAs($user);

        $res = $this->putJson('/api/v1/auth/profile', [
            'name' => 'Sokha Chan',
            'khmer_name' => 'សុខា ចាន់',
            'phone' => '+855 12 345 678',
            'address' => 'Phnom Penh, Cambodia',
            'timezone' => 'Asia/Phnom_Penh',
            'currency' => 'KHR',
        ]);

        $res->assertOk()
            ->assertJsonPath('user.name', 'Sokha Chan')
            ->assertJsonPath('user.currency', 'KHR')
            ->assertJsonPath('user.employee.khmer_name', 'សុខា ចាន់')
            ->assertJsonPath('user.employee.phone', '+855 12 345 678');

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'phone' => '+855 12 345 678',
        ]);
    }

    public function test_user_can_upload_serve_and_delete_avatar_image(): void
    {
        Storage::fake('minio');
        config(['filesystems.default' => 'minio']);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        // Invalid file type rejected
        $badFile = UploadedFile::fake()->create('script.php', 10, 'application/x-php');
        $this->post('/api/v1/auth/profile/avatar', ['avatar' => $badFile], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // Valid PNG image uploaded
        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $img = UploadedFile::fake()->createWithContent('avatar.png', $pngBytes);

        $upload = $this->post('/api/v1/auth/profile/avatar', ['avatar' => $img], ['Accept' => 'application/json']);
        $upload->assertOk();

        $user->refresh();
        $this->assertNotNull($user->avatar_path);
        Storage::disk('minio')->assertExists($user->avatar_path);

        // Served publicly for <img> tags
        $this->get('/api/v1/auth/avatar/'.$user->id)->assertOk();

        // Deleted cleanly
        $this->deleteJson('/api/v1/auth/profile/avatar')->assertOk()
            ->assertJsonPath('user.avatar_path', null)
            ->assertJsonPath('user.avatar_url', null);

        $this->get('/api/v1/auth/avatar/'.$user->id)->assertStatus(404);
    }

    public function test_user_can_change_password_and_manage_sessions_and_contacts(): void
    {
        $user = User::factory()->create(['password' => Hash::make('OldPass123!')]);
        $other = User::factory()->create();

        $employee = Employee::create([
            'user_id' => $user->id,
            'employee_code' => 'EMP-901',
            'first_name' => 'Dara',
            'last_name' => 'Kim',
            'email' => $user->email,
            'job_title' => 'Designer',
            'hire_date' => '2026-01-01',
        ]);

        $otherToken = $other->createToken('other-device');
        $userToken = $user->createToken('my-laptop');

        Sanctum::actingAs($user);

        // Wrong current password rejected
        $this->postJson('/api/v1/auth/password', [
            'current_password' => 'WrongPass!',
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertStatus(422);

        // Valid password change succeeds
        $this->postJson('/api/v1/auth/password', [
            'current_password' => 'OldPass123!',
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertOk();
        $this->assertTrue(Hash::check('NewPass123!', $user->fresh()->password));

        // Sessions list & scoped revoke
        $this->getJson('/api/v1/auth/sessions')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson('/api/v1/auth/sessions/'.$otherToken->accessToken->id)->assertStatus(404);
        $this->deleteJson('/api/v1/auth/sessions/'.$userToken->accessToken->id)->assertOk();

        // Emergency contact CRUD
        $create = $this->postJson('/api/v1/auth/profile/contacts', [
            'name' => 'Malis Kim',
            'relationship' => 'Spouse',
            'phone' => '+855 99 111 222',
            'is_primary' => true,
        ]);
        $create->assertStatus(201);
        $contactId = $create->json('data.id');

        $this->deleteJson('/api/v1/auth/profile/contacts/'.$contactId)->assertOk();
        $this->assertDatabaseMissing('employee_contacts', ['id' => $contactId, 'employee_id' => $employee->id]);
    }
}
