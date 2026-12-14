<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Models\CustomReport;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\HrPolicy;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\PerformanceReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class AnalyticsAiController extends Controller
{
    public function hrAnalytics(): JsonResponse
    {
        $data = Cache::remember('hrm:analytics:summary', 60, function () {
            $active = Employee::where('employment_status', '!=', 'terminated')->count();
            $terminated = Employee::where('employment_status', 'terminated')->count();
            $total = max(1, $active + $terminated);
            $turnoverRate = round(($terminated / $total) * 100, 1);

            $lateOrAbsent = AttendanceLog::whereIn('status', ['late', 'absent'])->count();
            $totalAtt = max(1, AttendanceLog::count());
            $absenteeismRate = round(($lateOrAbsent / $totalAtt) * 100, 1);

            $avgSalary = round((float) EmployeeSalary::avg('base_salary'), 2);

            $byGender = Employee::selectRaw("COALESCE(gender, 'unspecified') as gender, count(*) as count")
                ->groupBy('gender')->pluck('count', 'gender');
            $byDept = Employee::join('departments', 'employees.department_id', '=', 'departments.id')
                ->selectRaw('departments.name as department, count(*) as count')
                ->groupBy('departments.name')->pluck('count', 'department');

            // Predictive Attrition Risk (heuristic scoring based on tenure, reviews, leave usage)
            $predictions = Employee::with(['department:id,name', 'leaveBalances'])
                ->where('employment_status', 'active')
                ->get()
                ->map(function (Employee $emp) {
                    $tenureMonths = $emp->hire_date ? $emp->hire_date->diffInMonths(now()) : 12;
                    $latestReview = PerformanceReview::where('employee_id', $emp->id)->latest()->first();
                    $riskScore = 20;
                    if ($tenureMonths < 12) {
                        $riskScore += 18;
                    }
                    if ($latestReview && (float) $latestReview->performance_score < 3.0) {
                        $riskScore += 30;
                    } elseif ($latestReview && (float) $latestReview->performance_score >= 4.2) {
                        $riskScore -= 8;
                    }
                    $riskScore = max(5, min(95, $riskScore));

                    return [
                        'employee_id' => $emp->id,
                        'employee_code' => $emp->employee_code,
                        'full_name' => $emp->full_name,
                        'khmer_name' => $emp->khmer_name,
                        'department' => $emp->department?->name,
                        'attrition_risk_percent' => $riskScore,
                        'risk_level' => $riskScore >= 60 ? 'high' : ($riskScore >= 35 ? 'medium' : 'low'),
                        'trajectory' => $latestReview ? $latestReview->nine_box_label : 'Steady Growth',
                    ];
                })->values();

            return [
                'kpis' => [
                    'active_headcount' => $active,
                    'turnover_rate_percent' => $turnoverRate,
                    'absenteeism_rate_percent' => $absenteeismRate,
                    'avg_monthly_cost_per_employee' => $avgSalary,
                ],
                'diversity_by_gender' => $byGender,
                'headcount_by_department' => $byDept,
                'predictive_attrition' => $predictions,
            ];
        });

        return response()->json([
            ...$data,
            'custom_reports' => CustomReport::orderByDesc('created_at')->get(),
        ]);
    }

    public function storeCustomReport(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'dataset' => ['required', 'in:employees,leave_requests,payroll,attendance'],
            'fields' => ['required', 'array', 'min:1'],
            'schedule_cron' => ['nullable', 'string', 'max:40'],
            'recipient_email' => ['nullable', 'email'],
        ]);

        if ($validated['dataset'] === 'payroll' && ! $request->user()->hasPermission('payroll.manage')) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        $report = CustomReport::create([
            ...$validated,
            'created_by' => $request->user()->id,
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $report], 201);
    }

    public function runCustomReport(Request $request, CustomReport $customReport): JsonResponse
    {
        if ($customReport->dataset === 'payroll' && ! $request->user()->hasPermission('payroll.manage')) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }
        $rows = match ($customReport->dataset) {
            'employees' => Employee::select(['employee_code', 'first_name', 'last_name', 'email', 'job_title', 'employment_status', 'hire_date'])->limit(100)->get(),
            'leave_requests' => LeaveRequest::with('employee:id,first_name,last_name')->limit(100)->get(),
            'attendance' => AttendanceLog::with('employee:id,first_name,last_name')->limit(100)->get(),
            default => EmployeeSalary::with('employee:id,first_name,last_name')->limit(100)->get(),
        };

        return response()->json([
            'report' => $customReport->name,
            'dataset' => $customReport->dataset,
            'row_count' => $rows->count(),
            'rows' => $rows,
        ]);
    }

    public function aiAssistant(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
        ]);

        $locale = app()->getLocale();
        $isKm = $locale === 'km';
        $q = mb_strtolower($validated['message']);
        $emp = $request->user()?->employee;

        // 1. Leave Balance Intent
        if (str_contains($q, 'leave') || str_contains($q, 'balance') || str_contains($q, 'ច្បាប់') || str_contains($q, 'ឈប់សម្រាក')) {
            $balances = $emp
                ? LeaveBalance::with('leaveType')->where('employee_id', $emp->id)->where('year', (int) now()->year)->get()
                : collect();

            if ($balances->isEmpty()) {
                $reply = $isKm
                    ? 'មិនទាន់មានទិន្នន័យសមតុល្យច្បាប់ឈប់សម្រាកសម្រាប់គណនីរបស់អ្នកនៅឡើយទេ។'
                    : 'No leave balance records were found for your employee profile yet.';
            } else {
                $lines = $balances->map(fn ($b) => sprintf(
                    '- %s: %s %s',
                    $isKm && $b->leaveType->name_km ? $b->leaveType->name_km : $b->leaveType->name_en,
                    $b->available_days,
                    $isKm ? 'ថ្ងៃនៅសល់' : 'days available'
                ))->implode("\n");

                $reply = ($isKm ? "សមតុល្យច្បាប់ឈប់សម្រាករបស់អ្នកសម្រាប់ឆ្នាំនេះ៖\n" : "Here are your current leave balances:\n").$lines;
            }

            return response()->json(['reply' => $reply, 'intent' => 'leave_balance', 'locale' => $locale]);
        }

        // 2. Policy Lookup Intent
        if (str_contains($q, 'policy') || str_contains($q, 'conduct') || str_contains($q, 'គោលការណ៍')) {
            $policy = HrPolicy::where('is_active', true)->first();
            $reply = $policy
                ? ($isKm && $policy->content_km ? "{$policy->title_km}: {$policy->content_km}" : "{$policy->title_en}: {$policy->content_en}")
                : ($isKm ? 'មិនមានគោលការណ៍ត្រូវគ្នាទេ។' : 'No matching company policy was found.');

            return response()->json(['reply' => $reply, 'intent' => 'policy_lookup', 'locale' => $locale]);
        }

        // 3. Default helpful response
        $reply = $isKm
            ? 'សួស្តី! ខ្ញុំជាជំនួយការ AI របស់ប្រព័ន្ធ HRM។ អ្នកអាចសួរខ្ញុំអំពីសមតុល្យច្បាប់ឈប់សម្រាក (leave balance) ឬគោលការណ៍ក្រុមហ៊ុន (company policy)។'
            : 'Hello! I am your HRM AI Assistant. Ask me about your leave balance, company policies, or how to submit HR requests.';

        return response()->json(['reply' => $reply, 'intent' => 'general', 'locale' => $locale]);
    }
}
