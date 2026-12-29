<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\Phase2Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase10ExtrasTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(Phase2Seeder::class);
    }

    public function test_bilingual_hr_letter_generator_enforces_rbac(): void
    {
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();

        // Employee can generate own employment verification letter
        Sanctum::actingAs($empUser);
        $this->get('/api/v1/documents/letters/generate?type=employment_verification')
            ->assertOk()
            ->assertSee('Employment Verification Letter')
            ->assertSee('លិខិតបញ្ជាក់ការងារ');

        // Employee cannot generate warning_letter (403)
        $this->getJson('/api/v1/documents/letters/generate?type=warning_letter')
            ->assertStatus(403);

        // Admin can generate warning_letter for an employee
        Sanctum::actingAs($admin);
        $emp = Employee::where('employee_code', 'EMP-004')->firstOrFail();
        $this->get("/api/v1/documents/letters/generate?type=warning_letter&employee_id={$emp->id}")
            ->assertOk()
            ->assertSee('Official Written Warning Notice');
    }

    public function test_shift_roster_and_shift_swap_approval_flow(): void
    {
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();
        $mgrUser = User::where('email', 'manager@hrm.local')->firstOrFail();
        $shift = Shift::firstOrFail();

        Sanctum::actingAs($empUser);
        $this->getJson('/api/v1/attendance/roster')->assertOk()->assertJsonStructure(['shifts', 'assignments', 'swaps']);

        $swapId = $this->postJson('/api/v1/attendance/shift-swaps', [
            'shift_date' => now()->addDays(2)->toDateString(),
            'requested_shift_id' => $shift->id,
            'reason' => 'Family appointment',
        ])->assertStatus(201)->json('data.id');

        // Manager of EMP-004 approves swap
        Sanctum::actingAs($mgrUser);
        $this->postJson("/api/v1/attendance/shift-swaps/{$swapId}/decide", ['status' => 'approved'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
    }

    public function test_unified_company_calendar_returns_events(): void
    {
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/calendar/events?year=2026&month=12')
            ->assertOk()
            ->assertJsonStructure(['year', 'month', 'events']);
    }

    public function test_native_xlsx_export_and_bulk_approval(): void
    {
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();
        $emp = Employee::where('employee_code', 'EMP-004')->firstOrFail();
        Sanctum::actingAs($admin);

        $res = $this->get('/api/v1/exports/xlsx/employees');
        $res->assertOk();
        $this->assertStringStartsWith('PK', $res->getContent());

        $ot1 = OvertimeRequest::create([
            'employee_id' => $emp->id,
            'work_date' => now()->toDateString(),
            'hours' => 2,
            'rate_multiplier' => 1.5,
            'status' => 'pending',
        ]);
        $ot2 = OvertimeRequest::create([
            'employee_id' => $emp->id,
            'work_date' => now()->addDay()->toDateString(),
            'hours' => 3,
            'rate_multiplier' => 1.5,
            'status' => 'pending',
        ]);

        $this->postJson('/api/v1/approvals/bulk-decide', [
            'type' => 'overtime',
            'ids' => [$ot1->id, $ot2->id],
            'decision' => 'approved',
        ])->assertOk()->assertJsonPath('updated_count', 2);
    }

    public function test_custom_report_exports_csv_xlsx_and_printable_pdf(): void
    {
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $reportId = $this->postJson('/api/v1/analytics/reports', [
            'name' => 'Active Staff Roster',
            'dataset' => 'employees',
            'fields' => ['employee_code', 'first_name', 'job_title'],
        ])->assertStatus(201)->json('data.id');

        $this->get("/api/v1/analytics/reports/{$reportId}/export/csv")
            ->assertOk()
            ->assertSee('Employee Code');

        $xlsx = $this->get("/api/v1/analytics/reports/{$reportId}/export/xlsx")->assertOk();
        $this->assertStringStartsWith('PK', $xlsx->getContent());

        $this->get("/api/v1/analytics/reports/{$reportId}/export/print")
            ->assertOk()
            ->assertSee('Active Staff Roster');

        $this->deleteJson("/api/v1/analytics/reports/{$reportId}")->assertOk();
    }

    public function test_uploaded_pdf_streams_inline_for_in_app_viewer(): void
    {
        \Illuminate\Support\Facades\Storage::fake(config('filesystems.default'));
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $pdf = \Illuminate\Http\UploadedFile::fake()->create('handbook.pdf', 12, 'application/pdf');
        $docId = $this->post('/api/v1/documents', [
            'title_en' => 'Employee Handbook 2026',
            'category' => 'policy',
            'file' => $pdf,
        ])->assertStatus(201)->json('data.id');

        $res = $this->get("/api/v1/documents/{$docId}/view");
        $res->assertOk();
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('inline;', (string) $res->headers->get('Content-Disposition'));
    }

    public function test_documents_and_templates_full_crud_and_signature_request(): void
    {
        \Illuminate\Support\Facades\Storage::fake(config('filesystems.default'));
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();
        $employee = Employee::firstOrFail();
        Sanctum::actingAs($admin);

        // Document CRUD + New Version + Signature Request
        $pdf1 = \Illuminate\Http\UploadedFile::fake()->create('policy-v1.pdf', 10, 'application/pdf');
        $docId = $this->post('/api/v1/documents', [
            'title_en' => 'Remote Work Policy',
            'category' => 'policy',
            'access_level' => 'company',
            'file' => $pdf1,
        ])->assertStatus(201)->json('data.id');

        $this->putJson("/api/v1/documents/{$docId}", [
            'title_en' => 'Remote Work Policy (Updated)',
            'category' => 'compliance',
            'access_level' => 'manager',
            'requires_signature' => true,
        ])->assertOk()->assertJsonPath('data.title_en', 'Remote Work Policy (Updated)');

        $pdf2 = \Illuminate\Http\UploadedFile::fake()->create('policy-v2.pdf', 14, 'application/pdf');
        $this->post("/api/v1/documents/{$docId}/versions", [
            'change_summary' => 'Added hybrid schedule',
            'file' => $pdf2,
        ])->assertStatus(201);

        $sigId = $this->postJson("/api/v1/documents/{$docId}/request-signature", [
            'employee_id' => $employee->id,
        ])->assertStatus(201)->json('data.id');

        $this->deleteJson("/api/v1/documents/signatures/{$sigId}")->assertOk();
        $this->deleteJson("/api/v1/documents/{$docId}")->assertOk();

        // Template CRUD
        $tplId = $this->postJson('/api/v1/documents/templates', [
            'code' => 'TPL-NDA-01',
            'title_en' => 'NDA Template',
            'category' => 'contract',
            'body_en' => 'Standard confidentiality clause.',
        ])->assertStatus(201)->json('data.id');

        $this->putJson("/api/v1/documents/templates/{$tplId}", [
            'code' => 'TPL-NDA-01',
            'title_en' => 'NDA Template v2',
            'category' => 'contract',
            'body_en' => 'Updated confidentiality clause.',
        ])->assertOk()->assertJsonPath('data.title_en', 'NDA Template v2');

        $this->deleteJson("/api/v1/documents/templates/{$tplId}")->assertOk();
    }
}
