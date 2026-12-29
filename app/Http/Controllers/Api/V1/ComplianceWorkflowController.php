<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\ComplianceReminder;
use App\Models\DataConsent;
use App\Models\DataRetentionPolicy;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ComplianceWorkflowController extends Controller
{
    public function complianceOverview(Request $request): JsonResponse
    {
        $totalUsers = User::count();
        $mfaUsers = User::where('mfa_enabled', true)->count();
        $consentCount = DataConsent::where('granted', true)->count();

        $postureScore = min(100, 70
            + ($totalUsers > 0 ? (int) round(($mfaUsers / $totalUsers) * 15) : 0)
            + (DataRetentionPolicy::count() > 0 ? 10 : 0)
            + (AuditLog::count() > 0 ? 5 : 0));

        return response()->json([
            'security_posture' => [
                'score' => $postureScore,
                'mfa_adoption_percent' => $totalUsers > 0 ? round(($mfaUsers / $totalUsers) * 100, 1) : 0,
                'active_consents' => $consentCount,
                'audit_events' => AuditLog::count(),
                'gdpr_ready' => DataRetentionPolicy::count() > 0,
            ],
            'retention_policies' => DataRetentionPolicy::orderBy('entity_type')->get(),
            'consents' => DataConsent::where('user_id', $request->user()->id)->get(),
            'reminders' => ComplianceReminder::orderBy('due_date')->get(),
        ]);
    }

    public function updateConsent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'purpose' => ['required', 'in:personal_data,payroll_processing,analytics,marketing'],
            'granted' => ['required', 'boolean'],
        ]);

        $consent = DataConsent::updateOrCreate(
            ['user_id' => $request->user()->id, 'purpose' => $validated['purpose']],
            ['granted' => $validated['granted'], 'consented_at' => now()]
        );

        AuditLogService::record('consent_updated', $consent, null, $consent->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $consent]);
    }

    public function runRetentionCheck(): JsonResponse
    {
        $policies = DataRetentionPolicy::all();
        foreach ($policies as $p) {
            $p->update(['last_executed_at' => now()]);
        }
        AuditLogService::record('retention_scan', 'DataRetentionPolicy', null, ['policies_checked' => $policies->count()]);

        return response()->json(['message' => __('messages.crud.updated'), 'checked_count' => $policies->count()]);
    }

    public function workflows(): JsonResponse
    {
        return response()->json(['data' => WorkflowDefinition::orderBy('module')->get()]);
    }

    public function storeWorkflow(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_en' => ['required', 'string', 'max:150'],
            'name_km' => ['nullable', 'string', 'max:150'],
            'module' => ['required', 'in:leave,expense,requisition,employee_change'],
            'steps' => ['required', 'array', 'min:1'],
        ]);

        $wf = WorkflowDefinition::create($validated);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $wf], 201);
    }

    public function notifications(Request $request): JsonResponse
    {
        $items = AppNotification::where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        return response()->json([
            'unread_count' => $items->whereNull('read_at')->count(),
            'data' => $items,
        ]);
    }

    public function markNotificationRead(Request $request, AppNotification $appNotification): JsonResponse
    {
        abort_unless($appNotification->user_id === $request->user()->id, 403);
        $appNotification->update(['read_at' => now()]);

        return response()->json(['message' => __('messages.crud.updated')]);
    }

    public function markAllNotificationsRead(Request $request): JsonResponse
    {
        AppNotification::where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['message' => __('messages.crud.updated')]);
    }
}
