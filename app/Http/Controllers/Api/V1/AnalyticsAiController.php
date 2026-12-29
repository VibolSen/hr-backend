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
use App\Services\SimpleXlsxExporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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

    public function exportCustomReport(Request $request, CustomReport $customReport, string $format): Response|JsonResponse
    {
        if ($customReport->dataset === 'payroll' && ! $request->user()->hasPermission('payroll.manage')) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }
        if (! in_array($format, ['csv', 'xlsx', 'print'], true)) {
            return response()->json(['message' => __('messages.crud.not_found')], 404);
        }

        [$headers, $rows] = $this->buildReportTable($customReport);
        $safeBase = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $customReport->name) ?: 'custom_report';

        if ($format === 'xlsx') {
            $binary = SimpleXlsxExporter::build($customReport->name, $headers, $rows);

            return response($binary, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$safeBase}.xlsx\"",
            ]);
        }

        if ($format === 'csv') {
            $csvSafe = static function (mixed $val): string {
                $str = (string) ($val ?? '');
                if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    $str = "'" . $str;
                }

                return '"' . str_replace('"', '""', $str) . '"';
            };
            $lines = [implode(',', array_map($csvSafe, $headers))];
            foreach ($rows as $row) {
                $lines[] = implode(',', array_map($csvSafe, $row));
            }

            return response("\xEF\xBB\xBF" . implode("\r\n", $lines), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$safeBase}.csv\"",
            ]);
        }

        $title = e($customReport->name);
        $dataset = e($customReport->dataset);
        $generated = now()->format('Y-m-d H:i');
        $thHtml = implode('', array_map(fn ($h) => '<th>' . e($h) . '</th>', $headers));
        $trHtml = implode('', array_map(
            fn ($r) => '<tr>' . implode('', array_map(fn ($c) => '<td>' . e((string) ($c ?? '')) . '</td>', $r)) . '</tr>',
            $rows
        ));

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<title>{$title} — HRM Report</title>
<style>
  body { font-family: system-ui, -apple-system, 'Noto Sans Khmer', sans-serif; color: #0f172a; margin: 28px; }
  .hdr { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #2563eb; padding-bottom: 12px; margin-bottom: 18px; }
  h1 { margin: 0; font-size: 19px; color: #1e3a8a; }
  table { width: 100%; border-collapse: collapse; font-size: 12px; }
  th, td { padding: 8px 10px; border-bottom: 1px solid #e2e8f0; text-align: left; }
  th { background: #eff6ff; color: #1e3a8a; font-weight: 700; }
  @media print { .no-print { display: none; } body { margin: 0; } }
</style>
</head>
<body>
  <div class="hdr">
    <div>
      <h1>{$title}</h1>
      <div style="font-size:12px;color:#64748b;">Dataset: {$dataset} · Generated: {$generated}</div>
    </div>
    <button class="no-print" onclick="window.print()" style="padding:8px 14px;background:#2563eb;color:#fff;border:none;border-radius:8px;cursor:pointer;font-weight:600;">Print / Save PDF</button>
  </div>
  <table>
    <thead><tr>{$thHtml}</tr></thead>
    <tbody>{$trHtml}</tbody>
  </table>
</body>
</html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    public function destroyCustomReport(CustomReport $customReport): JsonResponse
    {
        $customReport->delete();

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    /**
     * @return array{0: array<int, string>, 1: array<int, array<int, string|int|float|null>>}
     */
    private function buildReportTable(CustomReport $customReport): array
    {
        if ($customReport->dataset === 'employees') {
            $headers = ['Employee Code', 'First Name', 'Last Name', 'Email', 'Job Title', 'Status', 'Hire Date'];
            $rows = Employee::orderBy('employee_code')->limit(500)->get()->map(fn ($e) => [
                $e->employee_code, $e->first_name, $e->last_name, $e->email, $e->job_title, $e->employment_status, $e->hire_date?->toDateString() ?? '',
            ])->all();

            return [$headers, $rows];
        }

        if ($customReport->dataset === 'leave_requests') {
            $headers = ['ID', 'Employee', 'Start Date', 'End Date', 'Days', 'Status'];
            $rows = LeaveRequest::with('employee:id,first_name,last_name')->orderByDesc('start_date')->limit(500)->get()->map(fn ($l) => [
                $l->id, $l->employee?->full_name ?? '', $l->start_date?->toDateString() ?? '', $l->end_date?->toDateString() ?? '', (float) $l->total_days, $l->status,
            ])->all();

            return [$headers, $rows];
        }

        if ($customReport->dataset === 'attendance') {
            $headers = ['Date', 'Employee', 'Worked Minutes', 'Late Minutes', 'Status'];
            $rows = AttendanceLog::with('employee:id,first_name,last_name')->orderByDesc('work_date')->limit(500)->get()->map(fn ($a) => [
                $a->work_date?->toDateString() ?? '', $a->employee?->full_name ?? '', (int) $a->worked_minutes, (int) $a->late_minutes, $a->status,
            ])->all();

            return [$headers, $rows];
        }

        $headers = ['Employee', 'Base Salary', 'Allowances', 'Deductions', 'Currency'];
        $rows = EmployeeSalary::with('employee:id,first_name,last_name')->limit(500)->get()->map(fn ($s) => [
            $s->employee?->full_name ?? '', (float) $s->base_salary, (float) $s->monthly_allowances, (float) $s->monthly_deductions, $s->currency,
        ])->all();

        return [$headers, $rows];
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
