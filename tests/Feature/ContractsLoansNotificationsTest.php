<?php

namespace Tests\Feature;

use App\Models\CompanyAsset;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeeLoan;
use App\Models\PublicHoliday;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Phase2Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ContractsLoansNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(Phase2Seeder::class);
    }

    public function test_hr_can_crud_employee_contracts_and_detect_expiring_fdc(): void
    {
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();
        $employee = Employee::where('employee_code', 'EMP-004')->firstOrFail();
        Sanctum::actingAs($admin);

        $createRes = $this->postJson('/api/v1/contracts', [
            'employee_id' => $employee->id,
            'contract_type' => 'fdc',
            'start_date' => now()->subMonths(11)->toDateString(),
            'end_date' => now()->addDays(20)->toDateString(),
            'base_salary' => 1500,
            'currency' => 'USD',
        ]);

        $createRes->assertStatus(201)
            ->assertJsonPath('data.contract_type', 'fdc')
            ->assertJsonPath('data.is_expiring_soon', true);

        $contractId = $createRes->json('data.id');

        $this->getJson('/api/v1/contracts')
            ->assertOk()
            ->assertJsonPath('expiring_count', 1);

        $this->putJson("/api/v1/contracts/{$contractId}", [
            'contract_type' => 'udc',
            'end_date' => null,
            'base_salary' => 1700,
        ])->assertOk()->assertJsonPath('data.contract_type', 'udc');

        $this->deleteJson("/api/v1/contracts/{$contractId}")->assertOk();
        $this->assertNull(EmployeeContract::find($contractId));
    }

    public function test_employee_loan_is_approved_notified_and_auto_deducted_in_payroll(): void
    {
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();

        // 1. Employee requests a $300 salary advance with $150/month installment
        Sanctum::actingAs($empUser);
        $loanRes = $this->postJson('/api/v1/payroll/loans', [
            'loan_type' => 'salary_advance',
            'principal_amount' => 300,
            'installment_amount' => 150,
            'start_month' => '2026-12',
            'reason' => 'Emergency medical expense',
        ]);
        $loanRes->assertStatus(201)->assertJsonPath('data.status', 'pending');
        $loanId = $loanRes->json('data.id');

        // 2. Admin approves loan -> generates in-app notification for employee
        Sanctum::actingAs($admin);
        $this->postJson("/api/v1/payroll/loans/{$loanId}/decide", ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        // 3. Employee sees unread notification and marks all read
        Sanctum::actingAs($empUser);
        $notifRes = $this->getJson('/api/v1/notifications')->assertOk();
        $this->assertGreaterThanOrEqual(1, $notifRes->json('unread_count'));

        $this->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->getJson('/api/v1/notifications')
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        // 4. Admin runs payroll for 2026-12 -> $150 installment auto-deducted, balance becomes $150
        Sanctum::actingAs($admin);
        $this->postJson('/api/v1/payroll/runs/process', ['year' => 2026, 'month' => 12])
            ->assertStatus(201);

        $loan = EmployeeLoan::findOrFail($loanId);
        $this->assertEquals('150.00', (string) $loan->remaining_balance);
        $this->assertEquals('approved', $loan->status);
    }

    public function test_admin_can_update_public_holiday_and_company_asset(): void
    {
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $holiday = PublicHoliday::create([
            'name_en' => 'Water Festival',
            'name_km' => 'បុណ្យអុំទូក',
            'holiday_date' => '2026-11-24',
        ]);

        $this->putJson("/api/v1/leave/holidays/{$holiday->id}", [
            'name_en' => 'Water Festival Day 1',
            'holiday_date' => '2026-11-25',
        ])->assertOk()->assertJsonPath('data.name_en', 'Water Festival Day 1');

        $asset = CompanyAsset::create([
            'asset_tag' => 'AST-TEST-01',
            'name' => 'MacBook Pro 14',
            'category' => 'laptop',
            'status' => 'available',
        ]);

        $this->putJson("/api/v1/assets/{$asset->id}", [
            'name' => 'MacBook Pro 16',
            'serial_number' => 'SN-9999',
        ])->assertOk()->assertJsonPath('data.name', 'MacBook Pro 16');
    }

    public function test_manager_cannot_self_approve_or_approve_other_team_loans_and_mfa_disable_respects_policy(): void
    {
        $mgrUser = User::where('email', 'manager@hrm.local')->firstOrFail();
        $hrUser = User::where('email', 'hr@hrm.local')->firstOrFail();
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();

        // Manager requests own loan -> cannot self-approve (403)
        Sanctum::actingAs($mgrUser);
        $ownLoanId = $this->postJson('/api/v1/payroll/loans', [
            'loan_type' => 'salary_advance',
            'principal_amount' => 200,
            'installment_amount' => 100,
            'start_month' => '2026-12',
        ])->assertStatus(201)->json('data.id');

        $this->postJson("/api/v1/payroll/loans/{$ownLoanId}/decide", ['status' => 'approved'])
            ->assertStatus(403);

        // HR (not managed by manager@hrm.local) requests loan -> manager cannot approve (403)
        Sanctum::actingAs($hrUser);
        $hrLoanId = $this->postJson('/api/v1/payroll/loans', [
            'loan_type' => 'personal_loan',
            'principal_amount' => 400,
            'installment_amount' => 100,
            'start_month' => '2026-12',
        ])->assertStatus(201)->json('data.id');

        Sanctum::actingAs($mgrUser);
        $this->postJson("/api/v1/payroll/loans/{$hrLoanId}/decide", ['status' => 'approved'])
            ->assertStatus(403);

        // Enforce MFA for all_users -> user cannot disable MFA (403)
        Sanctum::actingAs($admin);
        $this->putJson('/api/v1/settings/security-policy', ['mfa_enforcement' => 'all_users'])->assertOk();
        $admin->forceFill(['mfa_enabled' => true])->save();

        $this->postJson('/api/v1/auth/mfa/disable', ['password' => 'password123'])
            ->assertStatus(403);
    }
}
