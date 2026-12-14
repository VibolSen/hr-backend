<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CostCenter;
use App\Models\Employee;
use App\Models\EmployeeChangeRequest;
use App\Models\ExpenseClaim;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Timesheet;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ManagerController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $isHr = $user->hasPermission('employees.manage');
        $managerEmp = $user->employee;

        $teamQuery = Employee::with(['department:id,name', 'location:id,name', 'team:id,name'])
            ->where('employment_status', '!=', 'terminated');

        if (! $isHr) {
            if (! $managerEmp) {
                $teamQuery->whereRaw('1 = 0');
            } else {
                $teamQuery->where('manager_id', $managerEmp->id);
            }
        }

        $team = $teamQuery->orderBy('employee_code')->get();
        $teamIds = $team->pluck('id')->all();
        $costCenters = CostCenter::where('is_active', true)->get();

        $pendingLeaves = LeaveRequest::with(['employee:id,employee_code,first_name,last_name,khmer_name', 'leaveType:id,name_en,name_km'])
            ->whereIn('status', ['pending_manager', 'pending_hr'])
            ->when(! $isHr, fn ($q) => $q->whereIn('employee_id', $teamIds))
            ->get();
        $pendingOvertime = OvertimeRequest::with('employee:id,employee_code,first_name,last_name,khmer_name')
            ->where('status', 'pending')
            ->when(! $isHr, fn ($q) => $q->whereIn('employee_id', $teamIds))
            ->get();
        $pendingTimesheets = Timesheet::with('employee:id,employee_code,first_name,last_name,khmer_name')
            ->where('status', 'submitted')
            ->when(! $isHr, fn ($q) => $q->whereIn('employee_id', $teamIds))
            ->get();
        $pendingExpenses = ExpenseClaim::with('employee:id,employee_code,first_name,last_name,khmer_name')
            ->where('status', 'pending')
            ->when(! $isHr, fn ($q) => $q->whereIn('employee_id', $teamIds))
            ->get();
        $changeRequests = EmployeeChangeRequest::with(['employee:id,employee_code,first_name,last_name,khmer_name', 'initiator:id,name'])
            ->when(! $isHr, fn ($q) => $q->whereIn('employee_id', $teamIds))
            ->orderByDesc('created_at')->get();

        return response()->json([
            'headcount' => $team->count(),
            'total_annual_budget' => (float) $costCenters->sum('annual_budget'),
            'team' => $team,
            'inbox' => [
                'leave_requests' => $pendingLeaves,
                'overtime_requests' => $pendingOvertime,
                'timesheets' => $pendingTimesheets,
                'expense_claims' => $pendingExpenses,
            ],
            'change_requests' => $changeRequests,
        ]);
    }

    public function initiateChange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'change_type' => ['required', 'in:promotion,transfer,salary_adjustment'],
            'proposed_changes' => ['required', 'array'],
            'effective_date' => ['required', 'date'],
            'justification' => ['nullable', 'string', 'max:1000'],
        ]);

        $change = EmployeeChangeRequest::create([
            ...$validated,
            'initiated_by' => $request->user()->id,
            'status' => 'pending',
        ]);

        AuditLogService::record('created', $change, null, $change->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $change->load('employee')], 201);
    }

    public function decideChange(Request $request, EmployeeChangeRequest $employeeChangeRequest): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:approved,rejected']]);

        $employeeChangeRequest->update([
            'status' => $validated['status'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        if ($validated['status'] === 'approved') {
            $emp = $employeeChangeRequest->employee;
            $changes = $employeeChangeRequest->proposed_changes;
            $empUpdate = array_filter([
                'job_title' => $changes['job_title'] ?? null,
                'grade' => $changes['grade'] ?? null,
                'department_id' => $changes['department_id'] ?? null,
            ], fn ($v) => $v !== null);

            if (! empty($empUpdate)) {
                $emp->update($empUpdate);
            }
        }

        AuditLogService::record($validated['status'], $employeeChangeRequest, null, $employeeChangeRequest->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $employeeChangeRequest->fresh()]);
    }
}
