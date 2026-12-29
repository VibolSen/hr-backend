<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\HrSystemSetting;
use App\Models\LeaveApproval;
use App\Models\LeaveBalance;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PublicHoliday;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LeaveController extends Controller
{
    public function leaveTypes(): JsonResponse
    {
        return response()->json(['data' => LeaveType::orderBy('code')->get()]);
    }

    public function storeLeaveType(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:leave_types,code'],
            'name_en' => ['required', 'string', 'max:100'],
            'name_km' => ['nullable', 'string', 'max:100'],
            'is_paid' => ['boolean'],
            'requires_attachment' => ['boolean'],
            'default_days_per_year' => ['required', 'numeric', 'min:0', 'max:365'],
            'max_carry_forward' => ['nullable', 'numeric', 'min:0', 'max:365'],
            'color' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
        ]);

        $type = LeaveType::create($validated);
        AuditLogService::record('created', $type, null, $type->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $type], 201);
    }

    public function updateLeaveType(Request $request, LeaveType $leaveType): JsonResponse
    {
        $validated = $request->validate([
            'name_en' => ['sometimes', 'string', 'max:100'],
            'name_km' => ['nullable', 'string', 'max:100'],
            'is_paid' => ['boolean'],
            'requires_attachment' => ['boolean'],
            'default_days_per_year' => ['sometimes', 'numeric', 'min:0', 'max:365'],
            'max_carry_forward' => ['nullable', 'numeric', 'min:0', 'max:365'],
            'color' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
        ]);

        $old = $leaveType->toArray();
        $leaveType->update($validated);
        AuditLogService::record('updated', $leaveType, $old, $leaveType->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $leaveType]);
    }

    public function policies(): JsonResponse
    {
        return response()->json([
            'data' => LeavePolicy::with(['leaveType:id,code,name_en,name_km,color', 'location:id,code,name'])->orderBy('id')->get(),
        ]);
    }

    public function storePolicy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'employment_type' => ['nullable', 'in:full_time,part_time,contract,intern'],
            'min_tenure_months' => ['nullable', 'integer', 'min:0'],
            'annual_entitlement' => ['required', 'numeric', 'min:0', 'max:365'],
            'accrual_frequency' => ['nullable', 'in:annual,monthly'],
            'carry_forward_limit' => ['nullable', 'numeric', 'min:0', 'max:365'],
            'is_active' => ['boolean'],
        ]);

        $policy = LeavePolicy::create($validated);
        AuditLogService::record('created', $policy, null, $policy->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $policy->load(['leaveType', 'location'])], 201);
    }

    public function destroyPolicy(LeavePolicy $leavePolicy): JsonResponse
    {
        $old = $leavePolicy->toArray();
        $leavePolicy->delete();
        AuditLogService::record('deleted', 'LeavePolicy', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function holidays(Request $request): JsonResponse
    {
        $query = PublicHoliday::with('location:id,name,code');
        if ($year = $request->integer('year')) {
            $query->whereYear('holiday_date', $year);
        }

        return response()->json(['data' => $query->orderBy('holiday_date')->get()]);
    }

    public function storeHoliday(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_en' => ['required', 'string', 'max:150'],
            'name_km' => ['nullable', 'string', 'max:150'],
            'holiday_date' => ['required', 'date'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'is_recurring' => ['boolean'],
        ]);

        $holiday = PublicHoliday::create($validated);
        AuditLogService::record('created', $holiday, null, $holiday->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $holiday], 201);
    }

    public function updateHoliday(Request $request, PublicHoliday $publicHoliday): JsonResponse
    {
        $validated = $request->validate([
            'name_en' => ['sometimes', 'string', 'max:150'],
            'name_km' => ['nullable', 'string', 'max:150'],
            'holiday_date' => ['sometimes', 'date'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'is_recurring' => ['boolean'],
        ]);

        $old = $publicHoliday->toArray();
        $publicHoliday->update($validated);
        AuditLogService::record('updated', $publicHoliday, $old, $publicHoliday->fresh()->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $publicHoliday->fresh()]);
    }

    public function destroyHoliday(PublicHoliday $publicHoliday): JsonResponse
    {
        $old = $publicHoliday->toArray();
        $publicHoliday->delete();
        AuditLogService::record('deleted', 'PublicHoliday', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function runAccrual(Request $request): JsonResponse
    {
        $year = $request->integer('year', (int) now()->year);
        $employees = Employee::where('employment_status', '!=', 'terminated')->get();
        $leaveTypes = LeaveType::where('is_active', true)->get();
        $updated = 0;

        foreach ($employees as $emp) {
            foreach ($leaveTypes as $type) {
                $policy = LeavePolicy::where('leave_type_id', $type->id)
                    ->where('is_active', true)
                    ->where(fn ($q) => $q->whereNull('location_id')->orWhere('location_id', $emp->location_id))
                    ->where(fn ($q) => $q->whereNull('employment_type')->orWhere('employment_type', $emp->employment_type))
                    ->orderByDesc('location_id')
                    ->first();

                $entitlement = $policy ? (float) $policy->annual_entitlement : (float) $type->default_days_per_year;
                $carryLimit = $policy ? (float) $policy->carry_forward_limit : (float) $type->max_carry_forward;

                $prev = LeaveBalance::where('employee_id', $emp->id)
                    ->where('leave_type_id', $type->id)
                    ->where('year', $year - 1)
                    ->first();

                $carryForward = $prev ? min(max($prev->available_days, 0), $carryLimit) : 0;

                LeaveBalance::updateOrCreate(
                    [
                        'employee_id' => $emp->id,
                        'leave_type_id' => $type->id,
                        'year' => $year,
                    ],
                    [
                        'entitled_days' => $entitlement,
                        'carried_forward_days' => $carryForward,
                        'accrued_days' => $entitlement,
                    ]
                );
                $updated++;
            }
        }

        AuditLogService::record('accrual', 'LeaveBalance', null, ['year' => $year, 'records_updated' => $updated]);

        return response()->json([
            'message' => __('messages.leave.accrual_completed'),
            'year' => $year,
            'records_updated' => $updated,
        ]);
    }

    public function balances(Request $request): JsonResponse
    {
        $year = $request->integer('year', (int) now()->year);
        $user = $request->user();
        $canViewAll = $user->hasPermission('leave.manage') || $user->hasPermission('leave.approve');
        $employeeId = $canViewAll
            ? ($request->integer('employee_id') ?: $user->employee?->id)
            : $user->employee?->id;

        if (! $canViewAll && ! $employeeId) {
            return response()->json(['data' => []]);
        }

        $query = LeaveBalance::with(['leaveType:id,code,name_en,name_km,color,is_paid', 'employee:id,employee_code,first_name,last_name'])
            ->where('year', $year);

        if ($employeeId) {
            $query->where('employee_id', $employeeId);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function requests(Request $request): JsonResponse
    {
        $user = $request->user();
        $canViewAll = $user->hasPermission('leave.manage') || $user->hasPermission('leave.approve');
        $query = LeaveRequest::with([
            'employee:id,employee_code,first_name,last_name,khmer_name,department_id',
            'employee.department:id,name',
            'leaveType:id,code,name_en,name_km,color',
            'approvals.approver:id,name',
        ]);

        if (! $canViewAll || $request->boolean('mine')) {
            if (! $user->employee) {
                return response()->json(['data' => []]);
            }
            $query->where('employee_id', $user->employee->id);
        }
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }
        if ($deptId = $request->integer('department_id')) {
            $query->whereHas('employee', fn ($q) => $q->where('department_id', $deptId));
        }

        return response()->json(['data' => $query->orderByDesc('created_at')->get()]);
    }

    public function storeRequest(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'leave_type_id' => ['required', 'integer', 'exists:leave_types,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'is_half_day' => ['boolean'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        $canImpersonate = $request->user()->hasPermission('leave.manage') || $request->user()->hasPermission('employees.manage');
        $employee = ($canImpersonate && isset($validated['employee_id']))
            ? Employee::findOrFail($validated['employee_id'])
            : $request->user()?->employee;

        if (! $employee) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $start = Carbon::parse($validated['start_date']);
        $end = Carbon::parse($validated['end_date']);
        $totalDays = ($validated['is_half_day'] ?? false)
            ? 0.5
            : $this->calculateWorkingDays($start, $end, $employee->location_id);

        $overlap = LeaveRequest::where('employee_id', $employee->id)
            ->whereIn('status', ['pending_manager', 'pending_hr', 'approved'])
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('start_date', [$start, $end])
                    ->orWhereBetween('end_date', [$start, $end])
                    ->orWhere(fn ($q2) => $q2->where('start_date', '<=', $start)->where('end_date', '>=', $end));
            })
            ->exists();

        if ($overlap) {
            return response()->json(['message' => __('messages.leave.overlap_detected')], 422);
        }

        $year = $start->year;
        $leaveType = LeaveType::findOrFail($validated['leave_type_id']);
        $balance = LeaveBalance::firstOrCreate(
            [
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'year' => $year,
            ],
            [
                'entitled_days' => $leaveType->default_days_per_year,
                'accrued_days' => $leaveType->default_days_per_year,
            ]
        );

        if ($leaveType->is_paid && $balance->available_days < $totalDays) {
            return response()->json(['message' => __('messages.leave.insufficient_balance')], 422);
        }

        $leaveRequest = DB::transaction(function () use ($employee, $leaveType, $start, $end, $totalDays, $validated, $balance) {
            $req = LeaveRequest::create([
                'employee_id' => $employee->id,
                'leave_type_id' => $leaveType->id,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
                'total_days' => $totalDays,
                'is_half_day' => $validated['is_half_day'] ?? false,
                'reason' => $validated['reason'] ?? null,
                'status' => $employee->manager?->user_id ? 'pending_manager' : 'pending_hr',
                'current_approver_id' => $employee->manager?->user_id,
            ]);

            $balance->increment('pending_days', $totalDays);
            AuditLogService::record('created', $req, null, $req->toArray());

            return $req;
        });

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $leaveRequest->load(['leaveType', 'employee']),
        ], 201);
    }

    public function decideRequest(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'comment' => ['nullable', 'string', 'max:500'],
        ]);

        if (! in_array($leaveRequest->status, ['pending_manager', 'pending_hr'], true)) {
            return response()->json(['message' => __('messages.leave.already_finalized')], 422);
        }

        $stage = $leaveRequest->status === 'pending_manager' ? 'manager' : 'hr';

        if ($stage === 'hr' && ! $request->user()->hasPermission('leave.approve_hr')) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        DB::transaction(function () use ($leaveRequest, $validated, $stage, $request) {
            $oldStatus = $leaveRequest->status;

            LeaveApproval::create([
                'leave_request_id' => $leaveRequest->id,
                'approver_id' => $request->user()->id,
                'stage' => $stage,
                'decision' => $validated['decision'],
                'comment' => $validated['comment'] ?? null,
            ]);

            $balance = LeaveBalance::where('employee_id', $leaveRequest->employee_id)
                ->where('leave_type_id', $leaveRequest->leave_type_id)
                ->where('year', $leaveRequest->start_date->year)
                ->first();

            if ($validated['decision'] === 'rejected') {
                $leaveRequest->update([
                    'status' => 'rejected',
                    'rejection_reason' => $validated['comment'] ?? null,
                ]);
                if ($balance) {
                    $balance->update(['pending_days' => max(0, (float) $balance->pending_days - (float) $leaveRequest->total_days)]);
                }
            } elseif ($stage === 'manager' && ! $request->user()->hasPermission('leave.approve_hr')) {
                $leaveRequest->update(['status' => 'pending_hr', 'current_approver_id' => null]);
            } else {
                $leaveRequest->update(['status' => 'approved', 'current_approver_id' => null]);
                if ($balance) {
                    $balance->update([
                        'pending_days' => max(0, (float) $balance->pending_days - (float) $leaveRequest->total_days),
                        'used_days' => (float) $balance->used_days + (float) $leaveRequest->total_days,
                    ]);
                }
            }

            AuditLogService::record($validated['decision'], $leaveRequest, ['status' => $oldStatus], ['status' => $leaveRequest->status]);
        });

        return response()->json([
            'message' => $validated['decision'] === 'approved' ? __('messages.leave.approved') : __('messages.leave.rejected'),
            'data' => $leaveRequest->fresh()->load(['employee', 'leaveType', 'approvals.approver:id,name']),
        ]);
    }

    public function cancelRequest(Request $request, LeaveRequest $leaveRequest): JsonResponse
    {
        $user = $request->user();
        $isOwner = $user->employee && $leaveRequest->employee_id === $user->employee->id;
        if (! $isOwner && ! $user->hasPermission('leave.manage')) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        if (! in_array($leaveRequest->status, ['pending_manager', 'pending_hr'], true)) {
            return response()->json(['message' => __('messages.leave.only_pending_cancel')], 422);
        }

        DB::transaction(function () use ($leaveRequest) {
            $oldStatus = $leaveRequest->status;
            $leaveRequest->update(['status' => 'cancelled']);

            $balance = LeaveBalance::where('employee_id', $leaveRequest->employee_id)
                ->where('leave_type_id', $leaveRequest->leave_type_id)
                ->where('year', $leaveRequest->start_date->year)
                ->first();

            if ($balance) {
                $balance->update(['pending_days' => max(0, (float) $balance->pending_days - (float) $leaveRequest->total_days)]);
            }

            AuditLogService::record('cancelled', $leaveRequest, ['status' => $oldStatus], ['status' => 'cancelled']);
        });

        return response()->json(['message' => __('messages.leave.cancelled'), 'data' => $leaveRequest->fresh()]);
    }

    public function teamCalendar(Request $request): JsonResponse
    {
        $month = $request->integer('month', (int) now()->month);
        $year = $request->integer('year', (int) now()->year);
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $query = LeaveRequest::with([
            'employee:id,employee_code,first_name,last_name,khmer_name,department_id',
            'employee.department:id,name',
            'leaveType:id,code,name_en,name_km,color',
        ])
            ->whereIn('status', ['pending_manager', 'pending_hr', 'approved'])
            ->whereDate('start_date', '<=', $end)
            ->whereDate('end_date', '>=', $start);

        if ($deptId = $request->integer('department_id')) {
            $query->whereHas('employee', fn ($q) => $q->where('department_id', $deptId));
        }

        $events = $query->orderBy('start_date')->get();

        // Detect department-level conflicts (2+ people from same department off on same day)
        $conflicts = [];
        $dayDeptMap = [];
        foreach ($events as $event) {
            $deptId = $event->employee?->department_id ?? 0;
            $cursor = $event->start_date->copy()->max($start);
            $limit = $event->end_date->copy()->min($end);
            while ($cursor->lte($limit)) {
                $key = $cursor->toDateString().':'.$deptId;
                $dayDeptMap[$key][] = $event->employee?->full_name;
                $cursor->addDay();
            }
        }
        foreach ($dayDeptMap as $key => $names) {
            if (count($names) >= 2) {
                [$date, $deptId] = explode(':', $key);
                $conflicts[] = ['date' => $date, 'department_id' => (int) $deptId, 'employees' => $names];
            }
        }

        $holidays = PublicHoliday::whereBetween('holiday_date', [$start, $end])->orderBy('holiday_date')->get();

        return response()->json([
            'month' => $month,
            'year' => $year,
            'events' => $events,
            'holidays' => $holidays,
            'conflicts' => $conflicts,
        ]);
    }

    private function calculateWorkingDays(Carbon $start, Carbon $end, ?int $locationId): float
    {
        $holidays = PublicHoliday::whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])
            ->where(fn ($q) => $q->whereNull('location_id')->orWhere('location_id', $locationId))
            ->pluck('holiday_date')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->all();

        $hrSettings = HrSystemSetting::current();
        $days = 0;
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            if ($hrSettings->isWorkingDay($cursor) && ! in_array($cursor->toDateString(), $holidays, true)) {
                $days++;
            }
            $cursor->addDay();
        }

        return max((float) $days, 1.0);
    }
}
