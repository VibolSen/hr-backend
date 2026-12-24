<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase6OperationsTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Super Admin', 'slug' => 'super_admin']);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_role_based_dashboard_summary_returns_kpis_and_trends(): void
    {
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/dashboard/summary?role_view=hr_admin')
            ->assertOk()
            ->assertJsonPath('active_view', 'hr_admin')
            ->assertJsonStructure([
                'active_view',
                'allowed_views',
                'kpis' => ['active_employees', 'departments', 'pending_leaves', 'open_jobs', 'preboarding_count'],
                'headcount_trend',
                'attendance_leave_trends',
                'leave_usage_breakdown',
            ]);
    }

    public function test_employee_dependents_crud_and_ownership_scoping(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $emp = Employee::create([
            'user_id' => $owner->id,
            'employee_code' => 'EMP-601',
            'first_name' => 'Sophea',
            'last_name' => 'Lim',
            'email' => $owner->email,
            'job_title' => 'Analyst',
            'hire_date' => '2026-01-01',
        ]);

        // Another standard user cannot read or add dependents to emp
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/employees/{$emp->id}/dependents")->assertStatus(403);

        // Owner can CRUD own dependents
        Sanctum::actingAs($owner);
        $created = $this->postJson("/api/v1/employees/{$emp->id}/dependents", [
            'full_name' => 'Rithy Lim',
            'relationship' => 'child',
            'date_of_birth' => '2020-05-12',
            'is_tax_dependent' => true,
            'is_insurance_beneficiary' => true,
        ])->assertStatus(201);

        $depId = $created->json('data.id');
        $this->getJson("/api/v1/employees/{$emp->id}/dependents")->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("/api/v1/employees/{$emp->id}/dependents/{$depId}")->assertOk();
    }

    public function test_team_attendance_manual_mark_bulk_import_and_reports(): void
    {
        $admin = $this->createSuperAdmin();
        $emp = Employee::create([
            'user_id' => $admin->id,
            'employee_code' => 'EMP-602',
            'first_name' => 'Bora',
            'last_name' => 'Chhim',
            'email' => 'bora@hrm.local',
            'job_title' => 'Lead',
            'hire_date' => '2026-01-01',
        ]);

        Sanctum::actingAs($admin);

        // Manual mark
        $this->postJson('/api/v1/attendance/mark', [
            'employee_id' => $emp->id,
            'work_date' => '2026-12-20',
            'status' => 'present',
            'clock_in_time' => '08:30',
            'clock_out_time' => '17:30',
        ])->assertStatus(201)->assertJsonPath('data.worked_minutes', 540);

        // Bulk import
        $this->postJson('/api/v1/attendance/import', [
            'rows' => [
                ['employee_code' => 'EMP-602', 'work_date' => '2026-12-21', 'status' => 'late', 'clock_in_time' => '09:30', 'clock_out_time' => '17:30'],
                ['employee_code' => 'UNKNOWN-999', 'work_date' => '2026-12-21', 'status' => 'present'],
            ],
        ])->assertOk()->assertJsonPath('imported', 1);

        // Team matrix & monthly reports
        $this->getJson('/api/v1/attendance/team?date=2026-12-20')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/attendance/reports?year=2026&month=12')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_preboarding_cases_and_milestone_toggling(): void
    {
        $admin = $this->createSuperAdmin();
        $cand = Candidate::create(['full_name' => 'Sreyneang Pov', 'email' => 'sreyneang@example.com', 'source' => 'linkedin']);
        Sanctum::actingAs($admin);

        $res = $this->postJson('/api/v1/lifecycle/preboarding/cases', [
            'candidate_id' => $cand->id,
            'expected_start_date' => '2027-01-15',
            'notes' => 'Senior Engineer hire',
        ])->assertStatus(201);

        $caseId = $res->json('data.id');
        $milestoneId = $res->json('data.milestones.0.id');

        $this->postJson("/api/v1/lifecycle/preboarding/milestones/{$milestoneId}/toggle")
            ->assertOk()
            ->assertJsonPath('data.is_completed', true);

        $this->patchJson("/api/v1/lifecycle/preboarding/cases/{$caseId}", [
            'background_check_status' => 'cleared',
            'welcome_kit_status' => 'shipped',
            'status' => 'ready_for_day1',
        ])->assertOk()->assertJsonPath('data.status', 'ready_for_day1');
    }
}
