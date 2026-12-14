<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ApiWebhook;
use App\Models\Employee;
use App\Models\IntegrationConnector;
use App\Models\LeaveBalance;
use App\Models\PayrollRun;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class IntegrationMcpController extends Controller
{
    public function overview(): JsonResponse
    {
        return response()->json([
            'connectors' => IntegrationConnector::orderBy('category')->get(),
            'webhooks' => ApiWebhook::orderByDesc('created_at')->get(),
            'mcp_tools' => $this->mcpToolDefinitions(),
        ]);
    }

    public function toggleConnector(Request $request, IntegrationConnector $integrationConnector): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'config' => ['nullable', 'array'],
        ]);

        $integrationConnector->update([
            'enabled' => $validated['enabled'],
            'config' => $validated['config'] ?? $integrationConnector->config,
            'last_synced_at' => $validated['enabled'] ? now() : $integrationConnector->last_synced_at,
        ]);

        AuditLogService::record('updated', $integrationConnector, null, $integrationConnector->only(['provider', 'enabled']));

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $integrationConnector->fresh()]);
    }

    public function storeWebhook(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'target_url' => ['required', 'url', 'max:500'],
            'events' => ['required', 'array', 'min:1'],
        ]);

        $hook = ApiWebhook::create([
            ...$validated,
            'secret' => 'whsec_'.Str::random(32),
            'is_active' => true,
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $hook], 201);
    }

    public function accountingJournalExport(): JsonResponse
    {
        $runs = PayrollRun::orderByDesc('year')->orderByDesc('month')->limit(6)->get();
        $entries = $runs->map(fn ($r) => [
            'journal_ref' => $r->run_code,
            'period' => sprintf('%04d-%02d', $r->year, $r->month),
            'debit_salary_expense' => (float) $r->total_gross,
            'credit_tax_and_nssf_payable' => (float) $r->total_deductions,
            'credit_cash_payroll_payable' => (float) $r->total_net,
        ]);

        return response()->json(['journal_entries' => $entries]);
    }

    // MCP Server Tool Discovery & Execution (Task 29)
    public function mcpTools(): JsonResponse
    {
        return response()->json([
            'protocol' => 'mcp-1.0',
            'server' => 'hrm-system-mcp',
            'tools' => $this->mcpToolDefinitions(),
        ]);
    }

    public function mcpCall(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tool' => ['required', 'string'],
            'arguments' => ['nullable', 'array'],
        ]);

        $args = $validated['arguments'] ?? [];
        $user = $request->user();

        return match ($validated['tool']) {
            'hrm.headcount_summary' => response()->json([
                'tool' => 'hrm.headcount_summary',
                'result' => [
                    'active_employees' => Employee::where('employment_status', 'active')->count(),
                    'total_employees' => Employee::count(),
                ],
            ]),
            'hrm.leave_balances' => (function () use ($user, $args) {
                $canManage = $user->hasPermission('leave.manage');
                $empId = $canManage ? ($args['employee_id'] ?? null) : $user->employee?->id;
                if (! $canManage && ! $empId) {
                    return response()->json(['tool' => 'hrm.leave_balances', 'result' => []]);
                }

                return response()->json([
                    'tool' => 'hrm.leave_balances',
                    'result' => LeaveBalance::with('leaveType:id,code,name_en,name_km')
                        ->when($empId, fn ($q) => $q->where('employee_id', $empId))
                        ->limit(20)->get(),
                ]);
            })(),
            default => response()->json(['message' => __('messages.crud.not_found')], 404),
        };
    }

    private function mcpToolDefinitions(): array
    {
        return [
            [
                'name' => 'hrm.headcount_summary',
                'description' => 'Return active and total employee headcount across the organization.',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
            ],
            [
                'name' => 'hrm.leave_balances',
                'description' => 'Query employee leave balances by optional employee_id.',
                'inputSchema' => ['type' => 'object', 'properties' => ['employee_id' => ['type' => 'integer']]],
            ],
        ];
    }
}
