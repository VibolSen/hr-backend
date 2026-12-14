<?php

namespace Tests\Feature;

use App\Models\IntegrationConnector;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase4IntelligenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_compliance_gdpr_workflows_and_notifications(): void
    {
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();

        $this->actingAs($admin)->getJson('/api/v1/compliance/overview')
            ->assertOk()
            ->assertJsonStructure(['security_posture', 'retention_policies', 'consents', 'reminders']);

        $this->actingAs($admin)->postJson('/api/v1/compliance/consents', [
            'purpose' => 'personal_data',
            'granted' => true,
        ])->assertOk();

        $this->actingAs($admin)->getJson('/api/v1/workflows')->assertOk();
        $this->actingAs($admin)->getJson('/api/v1/notifications')->assertOk()->assertJsonStructure(['unread_count', 'data']);
    }

    public function test_hr_analytics_custom_reports_bilingual_ai_and_mcp(): void
    {
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();

        // Standard + Predictive Analytics
        $this->actingAs($admin)->getJson('/api/v1/analytics/hr')
            ->assertOk()
            ->assertJsonStructure(['kpis', 'diversity_by_gender', 'headcount_by_department', 'predictive_attrition']);

        // Custom report create + execute
        $rep = $this->actingAs($admin)->postJson('/api/v1/analytics/reports', [
            'name' => 'Active Headcount Report',
            'dataset' => 'employees',
            'fields' => ['employee_code', 'first_name', 'job_title'],
        ])->assertStatus(201);

        $this->actingAs($admin)->getJson('/api/v1/analytics/reports/'.$rep->json('data.id').'/run')
            ->assertOk()
            ->assertJsonStructure(['report', 'dataset', 'row_count', 'rows']);

        // Conversational AI Assistant in English & Khmer
        $this->actingAs($admin)->withHeader('Accept-Language', 'en')
            ->postJson('/api/v1/ai/assistant', ['message' => 'What is my leave balance?'])
            ->assertOk()
            ->assertJsonPath('intent', 'leave_balance')
            ->assertJsonPath('locale', 'en');

        $this->actingAs($admin)->withHeader('Accept-Language', 'km')
            ->postJson('/api/v1/ai/assistant', ['message' => 'សមតុល្យច្បាប់ឈប់សម្រាក'])
            ->assertOk()
            ->assertJsonPath('intent', 'leave_balance')
            ->assertJsonPath('locale', 'km');

        // Integrations + MCP Tool Call
        $conn = IntegrationConnector::firstOrFail();
        $this->actingAs($admin)->patchJson("/api/v1/integrations/connectors/{$conn->id}", ['enabled' => true])->assertOk();

        $this->actingAs($admin)->getJson('/api/v1/mcp/tools')->assertOk()->assertJsonPath('protocol', 'mcp-1.0');
        $this->actingAs($admin)->postJson('/api/v1/mcp/call', ['tool' => 'hrm.headcount_summary'])
            ->assertOk()
            ->assertJsonStructure(['tool', 'result' => ['active_employees', 'total_employees']]);
    }
}
