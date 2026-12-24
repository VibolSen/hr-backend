<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AssetReturn;
use App\Models\Employee;
use App\Models\OffboardingCase;
use App\Models\OnboardingCase;
use App\Models\OnboardingTask;
use App\Models\OnboardingTemplate;
use App\Models\PreboardingCase;
use App\Models\PreboardingMilestone;
use App\Models\ProvisioningRequest;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OnboardingController extends Controller
{
    public function templates(): JsonResponse
    {
        return response()->json(['data' => OnboardingTemplate::orderBy('id')->get()]);
    }

    public function cases(Request $request): JsonResponse
    {
        $user = $request->user();
        $isHr = $user->hasPermission('employees.manage');
        $query = OnboardingCase::with([
            'employee:id,employee_code,first_name,last_name,khmer_name,job_title',
            'tasks',
            'provisioningRequests',
        ]);

        if (! $isHr) {
            if (! $user->employee) {
                return response()->json(['data' => []]);
            }
            $query->where('employee_id', $user->employee->id);
        }

        return response()->json(['data' => $query->orderByDesc('created_at')->get()]);
    }

    public function storeCase(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'template_id' => ['nullable', 'integer', 'exists:onboarding_templates,id'],
            'start_date' => ['required', 'date'],
            'target_completion_date' => ['nullable', 'date'],
            'welcome_message_en' => ['nullable', 'string'],
            'welcome_message_km' => ['nullable', 'string'],
        ]);

        $case = OnboardingCase::create($validated);

        $template = isset($validated['template_id'])
            ? OnboardingTemplate::find($validated['template_id'])
            : OnboardingTemplate::where('is_active', true)->first();

        $defaultTasks = $template?->default_tasks ?? [
            ['title_en' => 'Collect signed contract, ID, and bank details', 'title_km' => 'ប្រមូលកិច្ចសន្យា អត្តសញ្ញាណប័ណ្ណ និងព័ត៌មានធនាគារ', 'assigned_role' => 'hr', 'category' => 'document'],
            ['title_en' => 'Provision laptop, company email, and VPN access', 'title_km' => 'រៀបចំកុំព្យូទ័រ អ៊ីមែលក្រុមហ៊ុន និងសិទ្ធិប្រើប្រាស់ VPN', 'assigned_role' => 'it', 'category' => 'provisioning'],
            ['title_en' => 'Schedule team welcome & 30-60-90 day goals', 'title_km' => 'រៀបចំការស្វាគមន៍ក្រុម និងគោលដៅ ៣០-៦០-៩០ ថ្ងៃ', 'assigned_role' => 'manager', 'category' => 'checklist'],
            ['title_en' => 'Complete welcome portal & security training', 'title_km' => 'បញ្ចប់ការណែនាំស្វាគមន៍ និងវគ្គសុវត្ថិភាព', 'assigned_role' => 'new_hire', 'category' => 'training'],
        ];

        foreach ($defaultTasks as $task) {
            $case->tasks()->create([
                'title_en' => $task['title_en'],
                'title_km' => $task['title_km'] ?? null,
                'assigned_role' => $task['assigned_role'],
                'category' => $task['category'] ?? 'checklist',
                'due_date' => $validated['target_completion_date'] ?? $validated['start_date'],
            ]);
        }

        ProvisioningRequest::create([
            'onboarding_case_id' => $case->id,
            'item_type' => 'laptop',
            'item_name' => 'Workstation Laptop & Access Badge',
            'status' => 'requested',
        ]);

        AuditLogService::record('created', $case, null, $case->toArray());

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $case->load(['employee', 'tasks', 'provisioningRequests']),
        ], 201);
    }

    public function toggleTask(Request $request, OnboardingTask $onboardingTask): JsonResponse
    {
        $user = $request->user();
        $case = $onboardingTask->onboardingCase;
        $isHr = $user->hasPermission('employees.manage');
        $isOwnNewHireTask = $user->employee
            && $case->employee_id === $user->employee->id
            && $onboardingTask->assigned_role === 'new_hire';

        if (! $isHr && ! $isOwnNewHireTask) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        $next = $onboardingTask->status === 'completed' ? 'pending' : 'completed';
        $onboardingTask->update([
            'status' => $next,
            'completed_at' => $next === 'completed' ? now() : null,
            'completed_by' => $next === 'completed' ? $user->id : null,
        ]);

        if ($case->tasks()->where('status', 'pending')->count() === 0) {
            $case->update(['status' => 'completed']);
        } else {
            $case->update(['status' => 'in_progress']);
        }

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $onboardingTask->fresh()]);
    }

    public function updateProvisioning(Request $request, ProvisioningRequest $provisioningRequest): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:requested,approved,provisioned']]);
        $provisioningRequest->update($validated);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $provisioningRequest]);
    }

    public function offboardingCases(): JsonResponse
    {
        return response()->json([
            'data' => OffboardingCase::with([
                'employee:id,employee_code,first_name,last_name,khmer_name,job_title,employment_status',
                'assetReturns',
            ])->orderByDesc('created_at')->get(),
        ]);
    }

    public function storeOffboarding(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'last_working_day' => ['required', 'date'],
            'reason' => ['required', 'in:resignation,retirement,termination,contract_end'],
            'final_settlement_amount' => ['nullable', 'numeric', 'min:0'],
            'assets' => ['nullable', 'array'],
        ]);

        $case = OffboardingCase::create([
            'employee_id' => $validated['employee_id'],
            'last_working_day' => $validated['last_working_day'],
            'reason' => $validated['reason'],
            'final_settlement_amount' => $validated['final_settlement_amount'] ?? 0,
        ]);

        $assets = $validated['assets'] ?? [
            ['asset_name' => 'Company Laptop', 'asset_tag' => 'LAP-001'],
            ['asset_name' => 'Office Access Badge', 'asset_tag' => 'BDG-001'],
        ];

        foreach ($assets as $asset) {
            $case->assetReturns()->create([
                'asset_name' => $asset['asset_name'],
                'asset_tag' => $asset['asset_tag'] ?? null,
            ]);
        }

        AuditLogService::record('created', $case, null, $case->toArray());

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $case->load(['employee', 'assetReturns']),
        ], 201);
    }

    public function updateOffboarding(Request $request, OffboardingCase $offboardingCase): JsonResponse
    {
        $validated = $request->validate([
            'exit_interview_notes' => ['nullable', 'string'],
            'exit_satisfaction_score' => ['nullable', 'integer', 'min:1', 'max:5'],
            'final_settlement_amount' => ['nullable', 'numeric', 'min:0'],
            'settlement_status' => ['sometimes', 'in:pending,calculated,paid'],
            'status' => ['sometimes', 'in:in_progress,completed'],
        ]);

        $offboardingCase->update($validated);
        AuditLogService::record('updated', $offboardingCase, null, $offboardingCase->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $offboardingCase->fresh()]);
    }

    public function markAssetReturned(Request $request, AssetReturn $assetReturn): JsonResponse
    {
        $validated = $request->validate(['condition' => ['nullable', 'in:good,damaged,missing']]);
        $assetReturn->update([
            'returned' => true,
            'condition' => $validated['condition'] ?? 'good',
            'returned_at' => now(),
        ]);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $assetReturn]);
    }

    public function runAutoDeactivation(): JsonResponse
    {
        $dueCases = OffboardingCase::with('employee.user')
            ->where('access_revoked', false)
            ->whereDate('last_working_day', '<=', today())
            ->get();

        $deactivated = 0;
        foreach ($dueCases as $case) {
            $emp = $case->employee;
            if ($emp) {
                $emp->update([
                    'employment_status' => 'terminated',
                    'termination_date' => $case->last_working_day,
                ]);
                if ($emp->user) {
                    $emp->user->update(['status' => 'inactive']);
                    $emp->user->tokens()->delete();
                }
            }
            $case->update([
                'access_revoked' => true,
                'access_revoked_at' => now(),
                'status' => 'completed',
            ]);
            AuditLogService::record('access_revoked', $case, null, ['employee_id' => $case->employee_id]);
            $deactivated++;
        }

        return response()->json([
            'message' => __('messages.crud.updated'),
            'deactivated_count' => $deactivated,
        ]);
    }

    public function preboardingCases(): JsonResponse
    {
        $cases = PreboardingCase::with([
            'candidate:id,full_name,email,phone',
            'milestones',
        ])->orderBy('expected_start_date')->get();

        return response()->json(['data' => $cases]);
    }

    public function storePreboarding(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'candidate_id' => ['required', 'integer', 'exists:candidates,id'],
            'application_id' => ['nullable', 'integer', 'exists:applications,id'],
            'expected_start_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        $case = PreboardingCase::create([
            ...$validated,
            'background_check_status' => 'pending',
            'welcome_kit_status' => 'pending',
            'status' => 'active',
        ]);

        $defaults = [
            ['title_en' => 'Collect signed offer & ID documents', 'title_km' => 'ប្រមូលលិខិតផ្តល់ការងារ និងអត្តសញ្ញាណប័ណ្ណ', 'due_days_before_start' => 14],
            ['title_en' => 'Complete background verification', 'title_km' => 'បញ្ចប់ការផ្ទៀងផ្ទាត់ប្រវត្តិ', 'due_days_before_start' => 7],
            ['title_en' => 'Prepare laptop & welcome kit', 'title_km' => 'រៀបចំកុំព្យូទ័រ និងកញ្ចប់ស្វាគមន៍', 'due_days_before_start' => 3],
        ];
        foreach ($defaults as $m) {
            $case->milestones()->create($m);
        }

        AuditLogService::record('created', $case, null, $case->toArray());

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $case->load(['candidate', 'milestones']),
        ], 201);
    }

    public function updatePreboarding(Request $request, PreboardingCase $preboardingCase): JsonResponse
    {
        $validated = $request->validate([
            'expected_start_date' => ['sometimes', 'date'],
            'background_check_status' => ['sometimes', 'in:pending,in_progress,cleared,flagged'],
            'welcome_kit_status' => ['sometimes', 'in:pending,ordered,shipped,delivered'],
            'documents_completed' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,ready_for_day1,converted,withdrawn'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ]);

        $preboardingCase->update($validated);

        return response()->json([
            'message' => __('messages.crud.updated'),
            'data' => $preboardingCase->fresh(['candidate', 'milestones']),
        ]);
    }

    public function togglePreboardingMilestone(PreboardingMilestone $preboardingMilestone): JsonResponse
    {
        $next = ! $preboardingMilestone->is_completed;
        $preboardingMilestone->update([
            'is_completed' => $next,
            'completed_at' => $next ? now() : null,
        ]);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $preboardingMilestone->fresh()]);
    }
}
