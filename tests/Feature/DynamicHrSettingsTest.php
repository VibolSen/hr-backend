<?php

namespace Tests\Feature;

use App\Models\GeoFence;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Phase2Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DynamicHrSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(Phase2Seeder::class);
    }

    public function test_dynamic_hr_rules_enforce_overtime_multiplier_strict_geofence_and_payroll_khr(): void
    {
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();

        // 1. Admin configures dynamic HR & Payroll rules
        Sanctum::actingAs($admin);
        $this->putJson('/api/v1/settings/hr-rules', [
            'working_days' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
            'late_grace_minutes' => 10,
            'overtime_weekday_multiplier' => 1.75,
            'overtime_holiday_multiplier' => 2.5,
            'strict_geofence' => true,
            'usd_to_khr_rate' => 4150,
            'default_tax_rate_percent' => 8,
            'default_nssf_rate_percent' => 2,
            'bank_transfer_format' => 'acleda',
        ])->assertOk()
            ->assertJsonPath('data.overtime_weekday_multiplier', 1.75)
            ->assertJsonPath('data.strict_geofence', true);

        // 2. Employee submits weekday OT -> automatically uses dynamic 1.75x multiplier
        Sanctum::actingAs($empUser);
        $this->postJson('/api/v1/attendance/overtime', [
            'work_date' => '2026-12-28', // Monday
            'hours' => 2,
            'reason' => 'Release support',
        ])->assertStatus(201)
            ->assertJsonPath('data.rate_multiplier', '1.75');

        // 3. Strict geofence rejects clock-in outside HQ geofence (422)
        GeoFence::firstOrCreate(['name' => 'HQ'], [
            'latitude' => 11.5564,
            'longitude' => 104.9282,
            'radius_meters' => 200,
            'is_active' => true,
        ]);
        $this->postJson('/api/v1/attendance/clock-in', [
            'latitude' => 13.3633, // Siem Reap (far outside Phnom Penh HQ)
            'longitude' => 103.8564,
        ])->assertStatus(422);

        // 4. Payroll run uses dynamic usd_to_khr_rate (4150)
        Sanctum::actingAs($admin);
        $runRes = $this->postJson('/api/v1/payroll/runs/process', ['year' => 2026, 'month' => 12])
            ->assertStatus(201);
        $firstSlip = $runRes->json('data.payslips.0');
        $this->assertEquals(4150, $firstSlip['breakdown']['usd_to_khr_rate']);

        // 5. Test notification channel & maintenance endpoints
        $this->getJson('/api/v1/settings/notification-channels')->assertOk();
        $this->postJson('/api/v1/settings/notification-channels/email/test')
            ->assertOk()
            ->assertJsonStructure(['message', 'delivery']);

        $this->postJson('/api/v1/settings/maintenance/offboarding-deactivate')->assertOk();
    }
}
