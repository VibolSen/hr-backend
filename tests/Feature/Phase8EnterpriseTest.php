<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase8EnterpriseTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Super Admin', 'slug' => 'super_admin']);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_company_branding_settings_and_minio_logo_upload(): void
    {
        Storage::fake('minio');
        config(['filesystems.default' => 'minio']);

        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);

        $this->putJson('/api/v1/settings/company', [
            'name_en' => 'Angkor Tech Co., Ltd',
            'name_km' => 'ក្រុមហ៊ុន អង្គរ ថេក',
            'tax_id' => 'K001-902100123',
            'nssf_number' => 'NSSF-KH-8899',
        ])->assertOk()
            ->assertJsonPath('data.name_en', 'Angkor Tech Co., Ltd')
            ->assertJsonPath('data.tax_id', 'K001-902100123');

        // SVG upload rejected (XSS prevention)
        $svg = UploadedFile::fake()->createWithContent('evil.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->post('/api/v1/settings/company/logo', ['logo' => $svg], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        $logo = UploadedFile::fake()->createWithContent('logo.png', $pngBytes);

        $this->post('/api/v1/settings/company/logo', ['logo' => $logo], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonStructure(['data' => ['logo_path', 'logo_url']]);

        $this->get('/api/v1/company/logo')->assertOk();
    }

    public function test_notification_channels_and_user_preferences(): void
    {
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/settings/notification-channels')->assertOk()->assertJsonCount(3, 'data');

        $this->putJson('/api/v1/settings/notification-channels/telegram', [
            'enabled' => true,
            'config_json' => ['bot_token' => 'demo-bot', 'chat_id' => '-1001234'],
        ])->assertOk()->assertJsonPath('data.enabled', true);

        $this->putJson('/api/v1/auth/notification-preferences', [
            'email_enabled' => true,
            'telegram_enabled' => true,
            'slack_enabled' => false,
            'in_app_enabled' => true,
        ])->assertOk()->assertJsonPath('data.telegram_enabled', true);
    }

    public function test_company_assets_crud_assign_return_and_global_search(): void
    {
        $admin = $this->createSuperAdmin();
        $emp = Employee::create([
            'user_id' => $admin->id,
            'employee_code' => 'EMP-801',
            'first_name' => 'Chanda',
            'last_name' => 'Keo',
            'email' => 'chanda@hrm.local',
            'job_title' => 'DevOps Engineer',
            'hire_date' => '2026-01-01',
        ]);

        Sanctum::actingAs($admin);

        $created = $this->postJson('/api/v1/assets', [
            'asset_tag' => 'AST-MAC-001',
            'name' => 'MacBook Pro 14 M4',
            'category' => 'laptop',
            'serial_number' => 'SN-99887766',
        ])->assertStatus(201);

        $assetId = $created->json('data.id');

        $this->postJson("/api/v1/assets/{$assetId}/assign", ['employee_id' => $emp->id])
            ->assertOk()
            ->assertJsonPath('data.status', 'assigned');

        $this->postJson("/api/v1/assets/{$assetId}/return")
            ->assertOk()
            ->assertJsonPath('data.status', 'available');

        $this->deleteJson("/api/v1/assets/{$assetId}")->assertOk();

        // Global search
        $this->getJson('/api/v1/search?q=Chanda')
            ->assertOk()
            ->assertJsonCount(1, 'employees');
    }
}
