<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\AttendanceLog;
use App\Models\Department;
use App\Models\Employee;
use App\Models\ExpenseClaim;
use App\Models\HelpdeskTicket;
use App\Models\JobPosting;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollRun;
use App\Models\PreboardingCase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $roles = $user->roles->pluck('slug')->all();

        $defaultRole = 'employee';
        if (in_array('super_admin', $roles, true)) {
            $defaultRole = 'super_admin';
        } elseif (in_array('hr_admin', $roles, true)) {
            $defaultRole = 'hr_admin';
        } elseif (in_array('manager', $roles, true)) {
            $defaultRole = 'manager';
        }

        $requestedView = $request->string('role_view')->toString();
        $allowedViews = ['employee'];
        if ($user->hasPermission('leave.approve')) {
            $allowedViews[] = 'manager';
        }
        if ($user->hasPermission('employees.manage')) {
            $allowedViews[] = 'hr_admin';
            $allowedViews[] = 'recruiter';
        }
        if ($user->hasPermission('payroll.manage')) {
            $allowedViews[] = 'finance';
        }
        if (in_array('super_admin', $roles, true)) {
            $allowedViews = ['super_admin', 'hr_admin', 'manager', 'finance', 'recruiter', 'employee'];
        }

        $activeView = in_array($requestedView, $allowedViews, true) ? $requestedView : $defaultRole;

        if ($activeView === 'employee') {
            return response()->json([
                'active_view' => 'employee',
                'allowed_views' => array_values(array_unique($allowedViews)),
                'kpis' => [
                    'active_employees' => 0,
                    'departments' => 0,
                    'pending_leaves' => 0,
                    'open_tickets' => 0,
                    'open_jobs' => 0,
                    'active_candidates' => 0,
                    'preboarding_count' => 0,
                    'latest_payroll_net' => 0,
                    'pending_expenses' => 0,
                    'today_present' => 0,
                ],
                'headcount_trend' => [],
                'attendance_leave_trends' => [],
                'leave_usage_breakdown' => [],
            ]);
        }

        $activeEmployees = Employee::where('employment_status', 'active')->count();
        $totalDepartments = Department::count();
        $pendingLeaves = LeaveRequest::where('status', 'pending')->count();
        $openTickets = HelpdeskTicket::whereIn('status', ['open', 'in_progress'])->count();
        $openJobs = JobPosting::where('status', 'open')->count();
        $activeCandidates = Application::whereNotIn('stage', ['hired', 'rejected'])->count();
        $preboardingCount = PreboardingCase::whereIn('status', ['active', 'ready_for_day1'])->count();
        $latestPayrollNet = (float) (PayrollRun::orderByDesc('year')->orderByDesc('month')->value('total_net') ?? 0);
        $pendingExpenses = ExpenseClaim::where('status', 'pending')->count();
        $todayPresent = AttendanceLog::whereDate('work_date', today())->count();

        // 6-month Headcount & Attendance/Leave Trends
        $headcountTrend = [];
        $attendanceLeaveTrends = [];
        for ($i = 5; $i >= 0; $i--) {
            $monthStart = now()->subMonths($i)->startOfMonth();
            $monthEnd = now()->subMonths($i)->endOfMonth();
            $label = $monthStart->format('M Y');

            $hc = Employee::whereDate('hire_date', '<=', $monthEnd)
                ->where(function ($q) use ($monthStart) {
                    $q->whereNull('termination_date')
                        ->orWhereDate('termination_date', '>=', $monthStart);
                })
                ->count();

            $attCount = AttendanceLog::whereBetween('work_date', [$monthStart, $monthEnd])->count();
            $leaveDays = (float) LeaveRequest::where('status', 'approved')
                ->whereBetween('start_date', [$monthStart, $monthEnd])
                ->sum('total_days');

            $headcountTrend[] = ['month' => $label, 'headcount' => $hc];
            $attendanceLeaveTrends[] = [
                'month' => $label,
                'attendance' => $attCount,
                'leave_days' => round($leaveDays, 1),
            ];
        }

        // Leave usage breakdown by type
        $leaveUsageBreakdown = LeaveType::all()->map(function ($lt) {
            $days = (float) LeaveRequest::where('leave_type_id', $lt->id)
                ->where('status', 'approved')
                ->sum('total_days');

            return [
                'code' => $lt->code,
                'name_en' => $lt->name_en,
                'name_km' => $lt->name_km,
                'days' => round($days, 1),
                'color' => $lt->color ?: '#2563eb',
            ];
        })->values();

        return response()->json([
            'active_view' => $activeView,
            'allowed_views' => array_values(array_unique($allowedViews)),
            'kpis' => [
                'active_employees' => $activeEmployees,
                'departments' => $totalDepartments,
                'pending_leaves' => $pendingLeaves,
                'open_tickets' => $openTickets,
                'open_jobs' => $openJobs,
                'active_candidates' => $activeCandidates,
                'preboarding_count' => $preboardingCount,
                'latest_payroll_net' => $latestPayrollNet,
                'pending_expenses' => $pendingExpenses,
                'today_present' => $todayPresent,
            ],
            'headcount_trend' => $headcountTrend,
            'attendance_leave_trends' => $attendanceLeaveTrends,
            'leave_usage_breakdown' => $leaveUsageBreakdown,
        ]);
    }
}
