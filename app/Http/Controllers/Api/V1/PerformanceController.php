<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ContinuousFeedback;
use App\Models\Goal;
use App\Models\PerformanceImprovementPlan;
use App\Models\PerformanceReview;
use App\Models\ReviewCycle;
use App\Models\SuccessionPlan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PerformanceController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $isHrOrMgr = $user->hasPermission('employees.manage') || $user->hasPermission('leave.approve');
        $empId = $user->employee?->id;

        $goals = Goal::with('employee:id,employee_code,first_name,last_name,khmer_name')
            ->when(! $isHrOrMgr, fn ($q) => $empId ? $q->where('employee_id', $empId) : $q->whereRaw('1 = 0'))
            ->orderByDesc('created_at')->get();

        $feedback = ContinuousFeedback::with(['fromUser:id,name', 'toEmployee:id,first_name,last_name,khmer_name'])
            ->when(! $isHrOrMgr, fn ($q) => $q->where('is_public', true)->orWhere('to_employee_id', $empId)->orWhere('from_user_id', $user->id))
            ->orderByDesc('created_at')->limit(50)->get();

        $reviews = PerformanceReview::with(['employee:id,employee_code,first_name,last_name,khmer_name,job_title', 'cycle:id,name_en,name_km'])
            ->when(! $isHrOrMgr, fn ($q) => $empId ? $q->where('employee_id', $empId) : $q->whereRaw('1 = 0'))
            ->orderByDesc('created_at')->get();

        $pips = $isHrOrMgr
            ? PerformanceImprovementPlan::with('employee:id,first_name,last_name,khmer_name')->orderByDesc('created_at')->get()
            : collect();

        $succession = $user->hasPermission('employees.manage')
            ? SuccessionPlan::with(['incumbent:id,first_name,last_name', 'successor:id,first_name,last_name,job_title'])->get()
            : collect();

        return response()->json([
            'goals' => $goals,
            'feedback' => $feedback,
            'cycles' => ReviewCycle::orderByDesc('start_date')->get(),
            'reviews' => $reviews,
            'pips' => $pips,
            'succession_plans' => $succession,
        ]);
    }

    public function storeGoal(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'framework' => ['nullable', 'in:OKR,MBO'],
            'title_en' => ['required', 'string', 'max:200'],
            'title_km' => ['nullable', 'string', 'max:200'],
            'key_results' => ['nullable', 'string'],
            'progress_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'due_date' => ['nullable', 'date'],
        ]);

        $canAssignOthers = $request->user()->hasPermission('employees.manage') || $request->user()->hasPermission('leave.approve');
        $empId = ($canAssignOthers && isset($validated['employee_id']))
            ? $validated['employee_id']
            : $request->user()?->employee?->id;

        if (! $empId) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $goal = Goal::create([
            ...$validated,
            'employee_id' => $empId,
            'progress_percent' => $validated['progress_percent'] ?? 0,
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $goal->load('employee')], 201);
    }

    public function updateGoalProgress(Request $request, Goal $goal): JsonResponse
    {
        $user = $request->user();
        $isOwner = $user->employee && $goal->employee_id === $user->employee->id;
        if (! $isOwner && ! $user->hasPermission('employees.manage') && ! $user->hasPermission('leave.approve')) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        $validated = $request->validate([
            'progress_percent' => ['required', 'integer', 'min:0', 'max:100'],
            'status' => ['nullable', 'in:on_track,at_risk,completed'],
        ]);

        $goal->update([
            'progress_percent' => $validated['progress_percent'],
            'status' => $validated['status'] ?? ($validated['progress_percent'] >= 100 ? 'completed' : 'on_track'),
        ]);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $goal->fresh()]);
    }

    public function storeFeedback(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'to_employee_id' => ['required', 'integer', 'exists:employees,id'],
            'type' => ['required', 'in:praise,constructive,coaching'],
            'message' => ['required', 'string', 'max:1000'],
            'is_public' => ['boolean'],
        ]);

        $fb = ContinuousFeedback::create([
            ...$validated,
            'from_user_id' => $request->user()->id,
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $fb->load(['fromUser:id,name', 'toEmployee:id,first_name,last_name'])], 201);
    }

    public function storeReview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'review_cycle_id' => ['required', 'integer', 'exists:review_cycles,id'],
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'review_type' => ['required', 'in:self,manager,peer_360'],
            'performance_score' => ['required', 'numeric', 'min:1', 'max:5'],
            'potential_score' => ['required', 'numeric', 'min:1', 'max:5'],
            'summary' => ['nullable', 'string'],
        ]);

        $user = $request->user();
        if ($validated['review_type'] === 'manager' && ! $user->hasPermission('leave.approve') && ! $user->hasPermission('employees.manage')) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }
        if ($validated['review_type'] === 'self' && $user->employee && $validated['employee_id'] !== $user->employee->id) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        $perf = (float) $validated['performance_score'];
        $pot = (float) $validated['potential_score'];
        $nineBox = match (true) {
            $perf >= 4 && $pot >= 4 => 'Star / Top Talent',
            $perf >= 4 && $pot >= 2.5 => 'High Performer',
            $perf >= 2.5 && $pot >= 4 => 'High Potential',
            $perf < 2.5 && $pot < 2.5 => 'Needs Improvement (PIP)',
            default => 'Core Contributor',
        };

        $review = PerformanceReview::create([
            ...$validated,
            'reviewer_id' => $request->user()->id,
            'nine_box_label' => $nineBox,
            'status' => 'submitted',
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $review->load('employee')], 201);
    }

    public function storePip(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'title' => ['required', 'string', 'max:180'],
            'objectives' => ['required', 'string'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        $pip = PerformanceImprovementPlan::create($validated);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $pip], 201);
    }

    public function storeSuccession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'critical_role' => ['required', 'string', 'max:150'],
            'incumbent_employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'successor_employee_id' => ['required', 'integer', 'exists:employees,id'],
            'readiness' => ['required', 'in:ready_now,ready_1_year,ready_2_years'],
            'development_notes' => ['nullable', 'string'],
        ]);

        $plan = SuccessionPlan::create($validated);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $plan], 201);
    }
}
