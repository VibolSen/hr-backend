<?php

namespace Tests\Feature;

use App\Models\ApiWebhook;
use App\Models\Employee;
use App\Models\Goal;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\SignatureRequest;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_standard_employee_cannot_access_restricted_admin_or_payroll_endpoints(): void
    {
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();

        $this->actingAs($empUser)->getJson('/api/v1/analytics/hr')->assertStatus(403);
        $this->actingAs($empUser)->postJson('/api/v1/analytics/reports', [
            'name' => 'Salary Dump',
            'dataset' => 'payroll',
            'fields' => ['base_salary'],
        ])->assertStatus(403);
        $this->actingAs($empUser)->getJson('/api/v1/integrations/overview')->assertStatus(403);
        $this->actingAs($empUser)->getJson('/api/v1/integrations/accounting/journal')->assertStatus(403);
        $this->actingAs($empUser)->getJson('/api/v1/manager/overview')->assertStatus(403);
        $this->actingAs($empUser)->getJson('/api/v1/payroll/structures')->assertStatus(403);
        $this->actingAs($empUser)->getJson('/api/v1/payroll/runs')->assertStatus(403);
        $this->actingAs($empUser)->getJson('/api/v1/payroll/review-cycles')->assertStatus(403);
        $this->actingAs($empUser)->getJson('/api/v1/lifecycle/offboarding/cases')->assertStatus(403);
        $this->actingAs($empUser)->getJson('/api/v1/recruitment/overview')->assertStatus(403);
    }

    public function test_idor_protections_on_esign_leave_cancel_goals_and_webhook_secret(): void
    {
        $mgrUser = User::where('email', 'manager@hrm.local')->firstOrFail();
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();
        $adminUser = User::where('email', 'admin@hrm.local')->firstOrFail();

        // Manager cannot forge EMP-004's e-signature
        $sig = SignatureRequest::firstOrFail();
        $this->actingAs($mgrUser)->postJson("/api/v1/documents/signatures/{$sig->id}/sign", [
            'signer_name' => 'Forged',
            'signature_data' => 'Forged',
        ])->assertStatus(403);

        // Employee cannot cancel another employee's leave request
        $al = LeaveType::where('code', 'AL')->firstOrFail();
        $mgrLeave = LeaveRequest::create([
            'employee_id' => $mgrUser->employee->id,
            'leave_type_id' => $al->id,
            'start_date' => '2026-12-28',
            'end_date' => '2026-12-29',
            'total_days' => 2,
            'status' => 'pending_hr',
        ]);
        $this->actingAs($empUser)->postJson("/api/v1/leave/requests/{$mgrLeave->id}/cancel")->assertStatus(403);

        // Manager without leave.approve_hr cannot finalize a pending_hr request
        $this->actingAs($mgrUser)->postJson("/api/v1/leave/requests/{$mgrLeave->id}/decide", [
            'decision' => 'approved',
        ])->assertStatus(403);

        // Employee cannot update another employee's goal
        $mgrGoal = Goal::create([
            'employee_id' => $mgrUser->employee->id,
            'title_en' => 'Manager Goal',
            'progress_percent' => 10,
        ]);
        $this->actingAs($empUser)->patchJson("/api/v1/performance/goals/{$mgrGoal->id}", [
            'progress_percent' => 100,
        ])->assertStatus(403);

        // Webhook secret is hidden from JSON serialization
        ApiWebhook::create([
            'name' => 'Test Hook',
            'target_url' => 'https://example.com/hook',
            'events' => ['employee.created'],
            'secret' => 'whsec_super_secret',
        ]);
        $overview = $this->actingAs($adminUser)->getJson('/api/v1/integrations/overview')->assertOk();
        $this->assertArrayNotHasKey('secret', $overview->json('webhooks.0'));

        // Non-linked user gets empty payslips, not everyone's payslips
        $unlinked = User::create(['name' => 'No Emp', 'email' => 'noemp@hrm.local', 'password' => 'password123']);
        $this->actingAs($unlinked)->getJson('/api/v1/payroll/payslips')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_set_locale_uses_authenticated_user_db_locale_without_header(): void
    {
        $hrUser = User::where('email', 'hr@hrm.local')->firstOrFail(); // seeded with locale = km
        $token = $hrUser->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertHeader('Content-Language', 'km');
    }
}
