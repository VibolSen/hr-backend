<?php

namespace Tests\Feature;

use App\Models\Candidate;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase7PayrollTalentTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        $user = User::factory()->create();
        $role = Role::create(['name' => 'Super Admin', 'slug' => 'super_admin']);
        $user->roles()->attach($role->id);

        return $user;
    }

    public function test_payslip_print_statutory_csv_exports_global_config_and_ytd_cert(): void
    {
        $admin = $this->createSuperAdmin();
        $emp = Employee::create([
            'user_id' => $admin->id,
            'employee_code' => 'EMP-701',
            'first_name' => 'Kosal',
            'last_name' => 'Nhem',
            'email' => $admin->email,
            'job_title' => 'Finance Lead',
            'hire_date' => '2026-01-01',
        ]);

        $run = PayrollRun::create([
            'run_code' => 'PR-2026-12',
            'year' => 2026,
            'month' => 12,
            'status' => 'completed',
            'total_gross' => 2000,
            'total_deductions' => 190,
            'total_net' => 1810,
            'employee_count' => 1,
        ]);

        $payslip = Payslip::create([
            'payroll_run_id' => $run->id,
            'employee_id' => $emp->id,
            'base_salary' => 1800,
            'allowances' => 200,
            'overtime_pay' => 0,
            'gross_pay' => 2000,
            'tax_amount' => 150,
            'statutory_nssf' => 40,
            'other_deductions' => 0,
            'net_pay' => 1810,
            'currency' => 'USD',
            'status' => 'issued',
        ]);

        Sanctum::actingAs($admin);

        // Printable payslip HTML
        $this->get("/api/v1/payroll/payslips/{$payslip->id}/print")
            ->assertOk()
            ->assertSee('EMP-701')
            ->assertSee('1810');

        // GDT, NSSF & Bank Transfer CSV exports
        $this->get("/api/v1/payroll/runs/{$run->id}/export/gdt")->assertOk()->assertSee('tax_on_salary_usd');
        $this->get("/api/v1/payroll/runs/{$run->id}/export/nssf")->assertOk()->assertSee('nssf_contribution_usd');
        $this->get("/api/v1/payroll/runs/{$run->id}/export/bank-transfer")->assertOk()->assertSee('ABA_ACLEDA_BATCH');

        // Global Country Profiles & Payroll Groups
        $countries = $this->getJson('/api/v1/payroll/config/countries')->assertOk();
        $khId = $countries->json('countries.0.id');

        $this->postJson('/api/v1/payroll/config/groups', [
            'code' => 'PG-KH-MAIN',
            'name' => 'Cambodia Monthly Staff',
            'country_profile_id' => $khId,
            'pay_frequency' => 'monthly',
            'pay_day' => 25,
        ])->assertStatus(201);

        // YTD Tax Certificate
        $this->getJson('/api/v1/payroll/ytd-certificate?year=2026')
            ->assertOk()
            ->assertJsonPath('ytd_gross', 2000)
            ->assertJsonPath('ytd_tax', 150)
            ->assertJsonPath('ytd_nssf', 40)
            ->assertJsonPath('ytd_net', 1810);
    }

    public function test_talent_pool_and_agency_employee_referrals(): void
    {
        $admin = $this->createSuperAdmin();
        $cand = Candidate::create(['full_name' => 'Bopha Seng', 'email' => 'bopha@example.com', 'source' => 'linkedin']);
        Sanctum::actingAs($admin);

        // Talent Pool
        $entry = $this->postJson('/api/v1/recruitment/talent-pool', [
            'candidate_id' => $cand->id,
            'skills_tags' => ['Laravel', 'Next.js'],
            'availability_status' => 'available',
            'notes' => 'Strong finalist',
        ])->assertStatus(201);

        $this->getJson('/api/v1/recruitment/talent-pool')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson('/api/v1/recruitment/talent-pool/'.$entry->json('data.id'))->assertOk();

        // Referrals (Employee & Agency)
        $ref = $this->postJson('/api/v1/recruitment/referrals', [
            'candidate_name' => 'Veasna Meas',
            'candidate_email' => 'veasna@example.com',
            'referral_type' => 'agency',
            'agency_name' => 'Phnom Penh Talent Partners',
            'bonus_amount' => 500,
        ])->assertStatus(201);

        $refId = $ref->json('data.id');
        $this->patchJson("/api/v1/recruitment/referrals/{$refId}", ['status' => 'bonus_paid'])
            ->assertOk()
            ->assertJsonPath('data.status', 'bonus_paid');
    }
}
