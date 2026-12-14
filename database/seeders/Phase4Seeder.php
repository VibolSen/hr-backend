<?php

namespace Database\Seeders;

use App\Models\AppNotification;
use App\Models\ComplianceReminder;
use App\Models\DataRetentionPolicy;
use App\Models\IntegrationConnector;
use App\Models\User;
use App\Models\WorkflowDefinition;
use Illuminate\Database\Seeder;

class Phase4Seeder extends Seeder
{
    public function run(): void
    {
        DataRetentionPolicy::firstOrCreate(['entity_type' => 'employees'], ['retention_days' => 2555, 'auto_anonymize' => false]);
        DataRetentionPolicy::firstOrCreate(['entity_type' => 'candidates'], ['retention_days' => 365, 'auto_anonymize' => true]);
        DataRetentionPolicy::firstOrCreate(['entity_type' => 'audit_logs'], ['retention_days' => 1825, 'auto_anonymize' => false]);

        ComplianceReminder::firstOrCreate(['title_en' => 'Monthly NSSF & Tax on Salary Declaration (GDT)'], [
            'title_km' => 'ការប្រកាសពន្ធលើប្រាក់បៀវត្ស និង ប.ស.ស ប្រចាំខែ',
            'jurisdiction' => 'Cambodia GDT / NSSF',
            'due_date' => now()->addDays(15)->toDateString(),
            'status' => 'upcoming',
            'notes' => 'Submit monthly payroll withholding tax and NSSF contribution schedule.',
        ]);

        WorkflowDefinition::firstOrCreate(['module' => 'leave', 'name_en' => '2-Level Leave Approval with 48h Escalation'], [
            'name_km' => 'ការអនុម័តច្បាប់ ២ ដំណាក់កាល និងការបញ្ជូនបន្តក្រោយ ៤៨ ម៉ោង',
            'steps' => [
                ['level' => 1, 'role_slug' => 'manager', 'escalate_after_hours' => 48],
                ['level' => 2, 'role_slug' => 'hr_admin', 'escalate_after_hours' => 48],
            ],
        ]);

        $connectors = [
            ['google_workspace', 'Google Workspace (Directory & Calendar)', 'directory', true],
            ['microsoft_365', 'Microsoft 365 / Entra ID', 'directory', false],
            ['quickbooks', 'QuickBooks General Ledger Sync', 'accounting', false],
            ['xero', 'Xero Accounting Payroll Journal', 'accounting', false],
            ['mcp_server', 'Model Context Protocol (MCP) Enterprise Server', 'ai_mcp', true],
        ];
        foreach ($connectors as [$provider, $name, $cat, $enabled]) {
            IntegrationConnector::firstOrCreate(['provider' => $provider], [
                'display_name' => $name,
                'category' => $cat,
                'enabled' => $enabled,
            ]);
        }

        foreach (User::all() as $user) {
            AppNotification::firstOrCreate(
                ['user_id' => $user->id, 'title_en' => 'HRM System v1.0 Ready'],
                [
                    'channel' => 'in_app',
                    'title_km' => 'ប្រព័ន្ធ HRM ជំនាន់ ១.០ រួចរាល់សម្រាប់ប្រើប្រាស់',
                    'body_en' => 'All 4 HRM phases including bilingual English/Khmer AI Assistant and MCP APIs are live.',
                    'body_km' => 'ម៉ូឌុលទាំង ៤ ដំណាក់កាល រួមទាំងជំនួយការ AI ភាសាអង់គ្លេស/ខ្មែរ បានដំណើរការពេញលេញ។',
                ]
            );
        }
    }
}
