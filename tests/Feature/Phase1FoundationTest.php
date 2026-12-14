<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\TotpService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase1FoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_bilingual_en_and_km_locale_persists_and_localizes_api_messages(): void
    {
        // Invalid login in Khmer
        $khRes = $this->withHeader('Accept-Language', 'km')
            ->postJson('/api/v1/auth/login', [
                'email' => 'admin@hrm.local',
                'password' => 'wrong-password',
            ]);
        $khRes->assertStatus(401)
            ->assertHeader('Content-Language', 'km')
            ->assertJsonPath('message', 'អ៊ីមែល ឬពាក្យសម្ងាត់មិនត្រឹមត្រូវទេ។');

        // Login and switch preference to Khmer
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@hrm.local',
            'password' => 'password123',
        ])->assertOk();

        $token = $login->json('token');

        $this->withToken($token)
            ->patchJson('/api/v1/auth/preferences', ['locale' => 'km'])
            ->assertOk()
            ->assertJsonPath('user.locale', 'km')
            ->assertJsonPath('message', 'បានផ្លាស់ប្តូរភាសាដោយជោគជ័យ។');

        // Verify persisted in DB on /auth/me
        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.locale', 'km');
    }

    public function test_mfa_setup_enable_and_login_challenge(): void
    {
        $user = User::where('email', 'admin@hrm.local')->firstOrFail();
        $token = $user->createToken('test')->plainTextToken;

        $setup = $this->withToken($token)->postJson('/api/v1/auth/mfa/setup')->assertOk();
        $secret = $setup->json('secret');

        $code = app(TotpService::class)->getCode($secret);

        $this->withToken($token)
            ->postJson('/api/v1/auth/mfa/enable', ['code' => $code])
            ->assertOk()
            ->assertJsonStructure(['message', 'recovery_codes']);

        // Login without MFA code returns 202 mfa_required
        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@hrm.local',
            'password' => 'password123',
        ])->assertStatus(202)->assertJsonPath('mfa_required', true);

        // Login with valid TOTP code succeeds
        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@hrm.local',
            'password' => 'password123',
            'mfa_code' => $code,
        ])->assertOk()->assertJsonStructure(['token', 'user']);
    }

    public function test_rbac_enforcement_and_organization_core_hr_audit(): void
    {
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();
        $adminUser = User::where('email', 'admin@hrm.local')->firstOrFail();

        // Standard employee cannot manage roles
        $this->actingAs($empUser)
            ->postJson('/api/v1/rbac/roles', ['name' => 'Unauthorized Role'])
            ->assertStatus(403);

        // Admin can view org chart and create employee with custom field + bulk import
        $this->actingAs($adminUser)
            ->getJson('/api/v1/organization/org-chart')
            ->assertOk()
            ->assertJsonStructure(['reporting_tree', 'departments']);

        $create = $this->actingAs($adminUser)->postJson('/api/v1/employees', [
            'employee_code' => 'EMP-900',
            'first_name' => 'Sokha',
            'last_name' => 'Lim',
            'khmer_name' => 'លីម សុខា',
            'email' => 'sokha@hrm.local',
            'job_title' => 'QA Engineer',
            'hire_date' => '2026-01-15',
            'custom_fields' => ['nssf_number' => 'NSSF-8899'],
        ]);
        $create->assertStatus(201)->assertJsonPath('data.employee_code', 'EMP-900');

        // Bulk import dry-run + execute
        $this->actingAs($adminUser)->postJson('/api/v1/employees/import', [
            'dry_run' => false,
            'rows' => [[
                'employee_code' => 'EMP-901',
                'first_name' => 'Rithy',
                'last_name' => 'Chhim',
                'email' => 'rithy@hrm.local',
                'job_title' => 'Product Designer',
                'hire_date' => '2026-02-01',
                'department_code' => 'ENG',
                'location_code' => 'KH-PP',
            ]],
        ])->assertOk()->assertJsonPath('imported_count', 1);

        // Audit logs recorded
        $this->actingAs($adminUser)
            ->getJson('/api/v1/audit-logs')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_leave_workflow_and_ess_helpdesk(): void
    {
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();
        $adminUser = User::where('email', 'admin@hrm.local')->firstOrFail();
        $al = LeaveType::where('code', 'AL')->firstOrFail();

        // Submit leave request
        $leaveRes = $this->actingAs($empUser)->postJson('/api/v1/leave/requests', [
            'leave_type_id' => $al->id,
            'start_date' => '2026-12-21',
            'end_date' => '2026-12-22',
            'reason' => 'Family trip',
        ])->assertStatus(201);

        $leaveId = $leaveRes->json('data.id');

        // Approve leave request
        $this->actingAs($adminUser)
            ->postJson("/api/v1/leave/requests/{$leaveId}/decide", [
                'decision' => 'approved',
                'comment' => 'Enjoy your time off',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        // Team calendar returns event
        $this->actingAs($adminUser)
            ->getJson('/api/v1/leave/calendar?month=12&year=2026')
            ->assertOk()
            ->assertJsonStructure(['events', 'holidays', 'conflicts']);

        // ESS Dashboard & Helpdesk Ticket
        $this->actingAs($empUser)
            ->getJson('/api/v1/ess/dashboard')
            ->assertOk()
            ->assertJsonStructure(['stats', 'leave_balances', 'announcements', 'upcoming_holidays', 'celebrations']);

        $this->actingAs($empUser)
            ->postJson('/api/v1/ess/tickets', [
                'category' => 'payroll',
                'priority' => 'high',
                'subject' => 'Bank account update',
                'description' => 'Please update my payroll bank account.',
            ])
            ->assertStatus(201);
    }
}
