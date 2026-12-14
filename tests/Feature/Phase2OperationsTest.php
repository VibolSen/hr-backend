<?php

namespace Tests\Feature;

use App\Models\BenefitPlan;
use App\Models\Employee;
use App\Models\SignatureRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase2OperationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_attendance_geofence_overtime_and_timesheet_flow(): void
    {
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();
        $adminUser = User::where('email', 'admin@hrm.local')->firstOrFail();

        // Clock in within Phnom Penh HQ geo-fence
        $clockIn = $this->actingAs($empUser)->postJson('/api/v1/attendance/clock-in', [
            'source' => 'web',
            'latitude' => 11.5565,
            'longitude' => 104.9281,
        ]);
        $clockIn->assertStatus(201)->assertJsonPath('data.geo_verified', true);

        // Clock out
        $this->actingAs($empUser)->postJson('/api/v1/attendance/clock-out')->assertOk();

        // Overtime submit + approve
        $ot = $this->actingAs($empUser)->postJson('/api/v1/attendance/overtime', [
            'work_date' => '2026-12-14',
            'hours' => 3,
            'reason' => 'Release deployment',
        ])->assertStatus(201);

        $this->actingAs($adminUser)
            ->postJson('/api/v1/attendance/overtime/'.$ot->json('data.id').'/decide', ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        // Project timesheet submit + approve
        $ts = $this->actingAs($empUser)->postJson('/api/v1/attendance/timesheets', [
            'week_start' => '2026-12-14',
            'entries' => [
                ['entry_date' => '2026-12-14', 'project_code' => 'HRM-CORE', 'task_description' => 'Phase 2 APIs', 'hours' => 8, 'is_billable' => true],
            ],
        ])->assertStatus(201);

        $this->actingAs($adminUser)
            ->postJson('/api/v1/attendance/timesheets/'.$ts->json('data.id').'/decide', ['status' => 'approved'])
            ->assertOk();
    }

    public function test_onboarding_offboarding_and_auto_deactivation(): void
    {
        $adminUser = User::where('email', 'admin@hrm.local')->firstOrFail();
        $staff = Employee::where('employee_code', 'EMP-004')->firstOrFail();

        // Onboarding case creates tasks & provisioning request
        $onb = $this->actingAs($adminUser)->postJson('/api/v1/lifecycle/onboarding/cases', [
            'employee_id' => $staff->id,
            'start_date' => '2026-12-14',
        ])->assertStatus(201);

        $taskId = $onb->json('data.tasks.0.id');
        $this->actingAs($adminUser)
            ->postJson("/api/v1/lifecycle/onboarding/tasks/{$taskId}/toggle")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        // Offboarding case with last_working_day <= today triggers auto-deactivation
        $this->actingAs($adminUser)->postJson('/api/v1/lifecycle/offboarding/cases', [
            'employee_id' => $staff->id,
            'last_working_day' => today()->toDateString(),
            'reason' => 'resignation',
            'final_settlement_amount' => 1250,
        ])->assertStatus(201);

        $this->actingAs($adminUser)
            ->postJson('/api/v1/lifecycle/offboarding/auto-deactivate')
            ->assertOk()
            ->assertJsonPath('deactivated_count', 1);

        $this->assertEquals('terminated', $staff->fresh()->employment_status);
        $this->assertEquals('inactive', $staff->user->fresh()->status);
    }

    public function test_documents_esign_mss_payroll_benefits_and_expenses(): void
    {
        $adminUser = User::where('email', 'admin@hrm.local')->firstOrFail();
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();

        // E-Sign pending document
        $sig = SignatureRequest::firstOrFail();
        $this->actingAs($empUser)
            ->postJson("/api/v1/documents/signatures/{$sig->id}/sign", [
                'signer_name' => 'Bopha Meas',
                'signature_data' => 'Bopha Meas (Signed Digitally)',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'signed');

        // Manager overview & unified inbox
        $this->actingAs($adminUser)
            ->getJson('/api/v1/manager/overview')
            ->assertOk()
            ->assertJsonStructure(['headcount', 'total_annual_budget', 'team', 'inbox', 'change_requests']);

        // Process Payroll Run & verify payslips
        $run = $this->actingAs($adminUser)->postJson('/api/v1/payroll/runs/process', [
            'year' => 2026,
            'month' => 12,
        ])->assertStatus(201);
        $this->assertGreaterThan(0, (float) $run->json('data.total_net'));

        $this->actingAs($empUser)
            ->getJson('/api/v1/payroll/payslips?mine=1')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Benefit enrollment & Expense claim
        $plan = BenefitPlan::firstOrFail();
        $this->actingAs($empUser)->postJson("/api/v1/payroll/benefits/{$plan->id}/enroll")->assertStatus(201);

        $exp = $this->actingAs($empUser)->postJson('/api/v1/payroll/expenses', [
            'category' => 'travel',
            'expense_date' => '2026-12-14',
            'amount' => 45.50,
            'merchant' => 'PassApp',
            'description' => 'Client site visit',
        ])->assertStatus(201);

        $this->actingAs($adminUser)
            ->postJson('/api/v1/payroll/expenses/'.$exp->json('data.id').'/decide', ['status' => 'reimbursed'])
            ->assertOk()
            ->assertJsonPath('data.status', 'reimbursed');
    }
}
