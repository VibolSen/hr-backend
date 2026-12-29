<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\AttendanceLog;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeeSalary;
use App\Models\ExpenseClaim;
use App\Models\Interview;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\Payslip;
use App\Models\PublicHoliday;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\ShiftSwapRequest;
use App\Models\Timesheet;
use App\Services\AuditLogService;
use App\Services\SimpleXlsxExporter;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class HrExtrasController extends Controller
{
    // ── Task 56: 1-Click Bilingual HR Letter & Certificate Generator (PDF) ─

    public function generateLetter(Request $request): Response|JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:employment_verification,salary_confirmation,probation_completion,warning_letter'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $user = $request->user();
        $canManage = $user->hasPermission('employees.manage');
        $type = $validated['type'];

        if (! $canManage && in_array($type, ['probation_completion', 'warning_letter'], true)) {
            return response()->json(['message' => __('messages.auth.forbidden')], 403);
        }

        $employeeId = ($canManage && ! empty($validated['employee_id']))
            ? (int) $validated['employee_id']
            : $user->employee?->id;

        if (! $employeeId) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $emp = Employee::with(['department', 'location'])->findOrFail($employeeId);
        $company = CompanySetting::first();
        $sal = EmployeeSalary::where('employee_id', $emp->id)->first();
        $activeContract = EmployeeContract::where('employee_id', $emp->id)->where('status', 'active')->latest('start_date')->first();
        $baseSalary = $sal ? (float) $sal->base_salary : (float) ($activeContract?->base_salary ?? 0);
        $currency = $sal?->currency ?? $activeContract?->currency ?? 'USD';

        $titles = [
            'employment_verification' => ['Employment Verification Letter', 'លិខិតបញ្ជាក់ការងារ'],
            'salary_confirmation' => ['Salary Confirmation Certificate', 'លិខិតបញ្ជាក់ប្រាក់បៀវត្សរ៍'],
            'probation_completion' => ['Probation Completion Confirmation', 'លិខិតបញ្ជាក់ការបញ្ចប់រយៈពេលសាកល្បង'],
            'warning_letter' => ['Official Written Warning Notice', 'លិខិតព្រមានជាផ្លូវការ'],
        ];
        [$titleEn, $titleKm] = $titles[$type];

        $companyEn = e($company?->company_name_en ?: 'HRM System');
        $companyKm = e($company?->company_name_km ?: '');
        $empName = e($emp->full_name);
        $empKhmer = $emp->khmer_name ? ' (' . e($emp->khmer_name) . ')' : '';
        $empCode = e($emp->employee_code);
        $jobTitle = e($emp->job_title);
        $dept = e($emp->department?->name ?? '—');
        $hireDate = e($emp->hire_date ? $emp->hire_date->format('Y-m-d') : '—');
        $today = now()->format('Y-m-d');
        $salaryFormatted = number_format($baseSalary, 2) . ' ' . e($currency);
        $noteHtml = ! empty($validated['note']) ? '<p style="margin-top:12px;"><strong>Additional Notes / កំណត់សម្គាល់៖</strong> ' . e($validated['note']) . '</p>' : '';

        $bodyEn = match ($type) {
            'employment_verification' => "This is to certify that <strong>{$empName}{$empKhmer}</strong> (Employee ID: <strong>{$empCode}</strong>) is currently employed with <strong>{$companyEn}</strong> as <strong>{$jobTitle}</strong> in the <strong>{$dept}</strong> department since <strong>{$hireDate}</strong>.",
            'salary_confirmation' => "This is to confirm that <strong>{$empName}{$empKhmer}</strong> (Employee ID: <strong>{$empCode}</strong>), serving as <strong>{$jobTitle}</strong> since <strong>{$hireDate}</strong>, receives a monthly base salary of <strong>{$salaryFormatted}</strong>.",
            'probation_completion' => "We are pleased to confirm that <strong>{$empName}{$empKhmer}</strong> (Employee ID: <strong>{$empCode}</strong>) has successfully completed the probation period as <strong>{$jobTitle}</strong> in the <strong>{$dept}</strong> department and is confirmed as a regular employee.",
            'warning_letter' => "This formal written warning is issued to <strong>{$empName}{$empKhmer}</strong> (Employee ID: <strong>{$empCode}</strong>, <strong>{$jobTitle}</strong>) regarding workplace policy/performance compliance. Immediate corrective action is expected in accordance with company policy.",
        };

        $bodyKm = match ($type) {
            'employment_verification' => "សូមបញ្ជាក់ថា <strong>{$empName}{$empKhmer}</strong> (លេខកូដបុគ្គលិក៖ <strong>{$empCode}</strong>) កំពុងបម្រើការងារនៅ <strong>{$companyEn}</strong> ក្នុងតួនាទីជា <strong>{$jobTitle}</strong> ផ្នែក <strong>{$dept}</strong> ចាប់តាំងពីថ្ងៃទី <strong>{$hireDate}</strong>។",
            'salary_confirmation' => "សូមបញ្ជាក់ថា <strong>{$empName}{$empKhmer}</strong> (លេខកូដបុគ្គលិក៖ <strong>{$empCode}</strong>) តួនាទី <strong>{$jobTitle}</strong> ទទួលបានប្រាក់បៀវត្សរ៍គោលប្រចាំខែចំនួន <strong>{$salaryFormatted}</strong>។",
            'probation_completion' => "យើងខ្ញុំសូមបញ្ជាក់ដោយក្តីរីករាយថា <strong>{$empName}{$empKhmer}</strong> (លេខកូដបុគ្គលិក៖ <strong>{$empCode}</strong>) បានបញ្ចប់រយៈពេលសាកល្បងការងារដោយជោគជ័យ និងត្រូវបានទទួលស្គាល់ជាបុគ្គលិកពេញសិទ្ធិ។",
            'warning_letter' => "លិខិតព្រមានជាផ្លូវការនេះត្រូវបានចេញជូន <strong>{$empName}{$empKhmer}</strong> (លេខកូដបុគ្គលិក៖ <strong>{$empCode}</strong>) ពាក់ព័ន្ធនឹងការអនុវត្តគោលការណ៍ក្រុមហ៊ុន។ សូមធ្វើការកែលម្អជាបន្ទាន់។",
        };

        $html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<title>{$titleEn} — {$empCode}</title>
<style>
  body { font-family: system-ui, -apple-system, 'Noto Sans Khmer', sans-serif; color: #0f172a; margin: 36px; line-height: 1.65; }
  .sheet { max-width: 740px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 16px; padding: 36px; }
  .hdr { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #2563eb; padding-bottom: 16px; margin-bottom: 24px; }
  h1 { margin: 0; font-size: 20px; color: #1e3a8a; }
  .sub { font-size: 13px; color: #475569; margin-top: 2px; }
  .title-box { text-align: center; margin: 20px 0 24px; }
  .title-box h2 { margin: 0; font-size: 18px; text-transform: uppercase; letter-spacing: 0.04em; }
  .title-box p { margin: 4px 0 0; font-size: 15px; color: #1d4ed8; }
  .sig { display: flex; justify-content: space-between; margin-top: 56px; font-size: 13px; }
  .sig div { width: 42%; border-top: 1px solid #94a3b8; padding-top: 8px; }
  @media print { .no-print { display: none; } body { margin: 0; } .sheet { border: none; } }
</style>
</head>
<body>
<div class="sheet">
  <div class="hdr">
    <div>
      <h1>{$companyEn}</h1>
      <div class="sub">{$companyKm}</div>
      <div class="sub">Date / កាលបរិច្ឆេទ៖ {$today}</div>
    </div>
    <button class="no-print" onclick="window.print()" style="padding:8px 14px;background:#2563eb;color:#fff;border:none;border-radius:8px;cursor:pointer;font-weight:600;">Print / Save PDF</button>
  </div>
  <div class="title-box">
    <h2>{$titleEn}</h2>
    <p>{$titleKm}</p>
  </div>
  <p>{$bodyEn}</p>
  <p style="margin-top:16px;">{$bodyKm}</p>
  {$noteHtml}
  <div class="sig">
    <div><strong>Human Resources Department</strong><br/>Authorized Signature &amp; Stamp</div>
    <div><strong>Employee Acknowledgment</strong><br/>{$empName} ({$empCode})</div>
  </div>
</div>
</body>
</html>
HTML;

        AuditLogService::record('letter_generated', $emp, null, ['type' => $type]);

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    // ── Task 57: Shift Roster & Shift Swap Requests ───────────────────────

    public function shiftRoster(Request $request): JsonResponse
    {
        $user = $request->user();
        $canManageOrg = $user->hasPermission('organization.manage');
        $canApprove = $user->hasPermission('leave.approve');

        $assignmentsQuery = ShiftAssignment::with([
            'employee:id,employee_code,first_name,last_name,khmer_name,job_title,manager_id',
            'shift:id,code,name_en,name_km,start_time,end_time',
        ])->orderByDesc('start_date');

        $swapsQuery = ShiftSwapRequest::with([
            'requester:id,employee_code,first_name,last_name,khmer_name,manager_id',
            'target:id,employee_code,first_name,last_name',
            'currentShift:id,code,name_en,name_km,start_time,end_time',
            'requestedShift:id,code,name_en,name_km,start_time,end_time',
        ])->orderByDesc('created_at');

        if (! $canManageOrg) {
            if (! $user->employee) {
                return response()->json([
                    'shifts' => Shift::orderBy('code')->get(),
                    'assignments' => [],
                    'swaps' => [],
                ]);
            }
            $empId = $user->employee->id;
            if ($canApprove) {
                $assignmentsQuery->where(function ($q) use ($empId) {
                    $q->where('employee_id', $empId)
                        ->orWhereHas('employee', fn ($e) => $e->where('manager_id', $empId));
                });
                $swapsQuery->where(function ($q) use ($empId) {
                    $q->where('requester_employee_id', $empId)
                        ->orWhereHas('requester', fn ($e) => $e->where('manager_id', $empId));
                });
            } else {
                $assignmentsQuery->where('employee_id', $empId);
                $swapsQuery->where('requester_employee_id', $empId);
            }
        }

        return response()->json([
            'shifts' => Shift::orderBy('code')->get(),
            'assignments' => $assignmentsQuery->limit(100)->get(),
            'swaps' => $swapsQuery->limit(50)->get(),
        ]);
    }

    public function storeShiftSwap(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->employee) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $validated = $request->validate([
            'shift_date' => ['required', 'date'],
            'requested_shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'target_employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $currentAssign = ShiftAssignment::where('employee_id', $user->employee->id)
            ->orderByDesc('start_date')
            ->first();

        $swap = ShiftSwapRequest::create([
            'requester_employee_id' => $user->employee->id,
            'target_employee_id' => $validated['target_employee_id'] ?? null,
            'shift_date' => $validated['shift_date'],
            'current_shift_id' => $currentAssign?->shift_id,
            'requested_shift_id' => $validated['requested_shift_id'],
            'reason' => $validated['reason'] ?? null,
            'status' => 'pending',
        ]);

        AuditLogService::record('created', $swap, null, $swap->toArray());

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $swap->load(['requester:id,employee_code,first_name,last_name', 'requestedShift:id,code,name_en,name_km']),
        ], 201);
    }

    public function decideShiftSwap(Request $request, ShiftSwapRequest $shiftSwapRequest): JsonResponse
    {
        $user = $request->user();
        $canManageOrg = $user->hasPermission('organization.manage');

        if ($user->employee && $shiftSwapRequest->requester_employee_id === $user->employee->id) {
            return response()->json(['message' => __('messages.auth.forbidden')], 403);
        }

        if (! $canManageOrg) {
            $shiftSwapRequest->loadMissing('requester:id,manager_id');
            if (! $user->employee || $shiftSwapRequest->requester?->manager_id !== $user->employee->id) {
                return response()->json(['message' => __('messages.auth.forbidden')], 403);
            }
        }

        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
        ]);

        if ($shiftSwapRequest->status !== 'pending') {
            return response()->json(['message' => __('messages.crud.validation_failed')], 422);
        }

        $old = $shiftSwapRequest->toArray();
        $shiftSwapRequest->update([
            'status' => $validated['status'],
            'decided_by' => $user->id,
            'decided_at' => now(),
        ]);

        if ($validated['status'] === 'approved') {
            ShiftAssignment::create([
                'employee_id' => $shiftSwapRequest->requester_employee_id,
                'shift_id' => $shiftSwapRequest->requested_shift_id,
                'start_date' => $shiftSwapRequest->shift_date->toDateString(),
                'end_date' => $shiftSwapRequest->shift_date->toDateString(),
            ]);
        }

        AuditLogService::record('decided', $shiftSwapRequest, $old, $shiftSwapRequest->fresh()->toArray());

        $emp = Employee::find($shiftSwapRequest->requester_employee_id);
        if ($emp?->user_id) {
            $approved = $validated['status'] === 'approved';
            AppNotification::create([
                'user_id' => $emp->user_id,
                'channel' => 'in_app',
                'title_en' => $approved ? 'Shift Swap Approved' : 'Shift Swap Rejected',
                'title_km' => $approved ? 'សំណើប្តូរវេនត្រូវបានអនុម័ត' : 'សំណើប្តូរវេនត្រូវបានបដិសេធ',
                'body_en' => "Your shift swap request for {$shiftSwapRequest->shift_date->toDateString()} was {$validated['status']}.",
                'body_km' => "សំណើប្តូរវេនថ្ងៃ {$shiftSwapRequest->shift_date->toDateString()} ត្រូវបាន" . ($approved ? 'អនុម័ត។' : 'បដិសេធ។'),
                'action_url' => '/attendance',
            ]);
        }

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $shiftSwapRequest->fresh()]);
    }

    // ── Task 58: Unified Company Calendar View ────────────────────────────

    public function companyCalendar(Request $request): JsonResponse
    {
        $year = $request->integer('year', (int) now()->year);
        $month = max(1, min(12, $request->integer('month', (int) now()->month)));
        $start = Carbon::create($year, $month, 1)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $user = $request->user();

        $events = [];

        // 1. Public Holidays
        $holidays = PublicHoliday::whereBetween('holiday_date', [$start->toDateString(), $end->toDateString()])->get();
        foreach ($holidays as $h) {
            $events[] = [
                'id' => "holiday-{$h->id}",
                'date' => $h->holiday_date->toDateString(),
                'type' => 'holiday',
                'title_en' => $h->name_en,
                'title_km' => $h->name_km ?: $h->name_en,
                'meta' => 'Public Holiday',
            ];
        }

        // 2. Approved Team Leaves
        $leaves = LeaveRequest::with(['employee:id,first_name,last_name,khmer_name', 'leaveType:id,name_en,name_km'])
            ->where('status', 'approved')
            ->where('start_date', '<=', $end->toDateString())
            ->where('end_date', '>=', $start->toDateString())
            ->get();

        foreach ($leaves as $lv) {
            $cur = Carbon::parse($lv->start_date)->max($start);
            $last = Carbon::parse($lv->end_date)->min($end);
            while ($cur->lte($last)) {
                $events[] = [
                    'id' => "leave-{$lv->id}-{$cur->toDateString()}",
                    'date' => $cur->toDateString(),
                    'type' => 'leave',
                    'title_en' => ($lv->employee?->full_name ?? 'Employee') . ' — ' . ($lv->leaveType?->name_en ?? 'Leave'),
                    'title_km' => ($lv->employee?->full_name ?? 'បុគ្គលិក') . ' — ' . ($lv->leaveType?->name_km ?: $lv->leaveType?->name_en ?: 'ច្បាប់'),
                    'meta' => $lv->leaveType?->name_en ?? 'Leave',
                ];
                $cur->addDay();
            }
        }

        // 3. Employee Birthdays & Work Anniversaries
        $activeEmployees = Employee::where('employment_status', 'active')
            ->get(['id', 'first_name', 'last_name', 'khmer_name', 'date_of_birth', 'hire_date', 'job_title']);

        foreach ($activeEmployees as $emp) {
            if ($emp->date_of_birth && (int) $emp->date_of_birth->month === $month) {
                $day = min((int) $emp->date_of_birth->day, $end->day);
                $events[] = [
                    'id' => "bday-{$emp->id}",
                    'date' => Carbon::create($year, $month, $day)->toDateString(),
                    'type' => 'birthday',
                    'title_en' => "{$emp->full_name}'s Birthday",
                    'title_km' => "ថ្ងៃខួបកំណើត {$emp->full_name}",
                    'meta' => $emp->job_title,
                ];
            }
            if ($emp->hire_date && (int) $emp->hire_date->month === $month && (int) $emp->hire_date->year < $year) {
                $years = $year - (int) $emp->hire_date->year;
                $day = min((int) $emp->hire_date->day, $end->day);
                $events[] = [
                    'id' => "anniv-{$emp->id}",
                    'date' => Carbon::create($year, $month, $day)->toDateString(),
                    'type' => 'anniversary',
                    'title_en' => "{$emp->full_name} ({$years} yr anniversary)",
                    'title_km' => "ខួបការងារ {$years} ឆ្នាំ — {$emp->full_name}",
                    'meta' => $emp->job_title,
                ];
            }
        }

        // 4. Interviews (HR / Recruiters with employees.manage only)
        if ($user->hasPermission('employees.manage')) {
            $interviews = Interview::with('application.candidate:id,full_name')
                ->whereBetween('scheduled_at', [$start, $end])
                ->get();
            foreach ($interviews as $iv) {
                $candName = $iv->application?->candidate?->full_name ?? 'Candidate';
                $events[] = [
                    'id' => "interview-{$iv->id}",
                    'date' => Carbon::parse($iv->scheduled_at)->toDateString(),
                    'type' => 'interview',
                    'title_en' => "Interview: {$candName}",
                    'title_km' => "សម្ភាសន៍៖ {$candName}",
                    'meta' => Carbon::parse($iv->scheduled_at)->format('H:i'),
                ];
            }
        }

        usort($events, fn ($a, $b) => strcmp($a['date'], $b['date']));

        return response()->json([
            'year' => $year,
            'month' => $month,
            'events' => $events,
        ]);
    }

    // ── Task 59a: Native Excel (.xlsx) Export ─────────────────────────────

    public function exportXlsx(Request $request, string $dataset): Response|JsonResponse
    {
        $user = $request->user();

        if ($dataset === 'employees') {
            abort_unless($user->hasPermission('employees.view'), 403);
            $headers = ['Employee Code', 'Full Name', 'Khmer Name', 'Email', 'Job Title', 'Department', 'Location', 'Status', 'Hire Date'];
            $rows = Employee::with(['department:id,name', 'location:id,name'])
                ->orderBy('employee_code')
                ->get()
                ->map(fn ($e) => [
                    $e->employee_code,
                    $e->full_name,
                    $e->khmer_name ?? '',
                    $e->email,
                    $e->job_title,
                    $e->department?->name ?? '',
                    $e->location?->name ?? '',
                    $e->employment_status,
                    $e->hire_date?->toDateString() ?? '',
                ])->all();
            $binary = SimpleXlsxExporter::build('Employees', $headers, $rows);
            $filename = 'employees_' . now()->format('Ymd') . '.xlsx';
        } elseif ($dataset === 'attendance') {
            abort_unless($user->hasPermission('leave.approve'), 403);
            $headers = ['Date', 'Employee Code', 'Full Name', 'Clock In', 'Clock Out', 'Worked Minutes', 'Late Minutes', 'Status'];
            $rows = AttendanceLog::with('employee:id,employee_code,first_name,last_name')
                ->orderByDesc('work_date')
                ->limit(500)
                ->get()
                ->map(fn ($l) => [
                    $l->work_date?->toDateString() ?? '',
                    $l->employee?->employee_code ?? '',
                    $l->employee?->full_name ?? '',
                    $l->clock_in_at?->format('H:i') ?? '',
                    $l->clock_out_at?->format('H:i') ?? '',
                    (int) $l->worked_minutes,
                    (int) $l->late_minutes,
                    $l->status,
                ])->all();
            $binary = SimpleXlsxExporter::build('Attendance', $headers, $rows);
            $filename = 'attendance_' . now()->format('Ymd') . '.xlsx';
        } elseif ($dataset === 'payroll') {
            abort_unless($user->hasPermission('payroll.manage'), 403);
            $headers = ['Run Code', 'Employee Code', 'Full Name', 'Base Salary', 'Allowances', 'Overtime', 'Gross Pay', 'GDT Tax', 'NSSF', 'Other/Loan Deductions', 'Net Pay', 'Currency'];
            $rows = Payslip::with(['payrollRun:id,run_code', 'employee:id,employee_code,first_name,last_name'])
                ->orderByDesc('id')
                ->limit(500)
                ->get()
                ->map(fn ($p) => [
                    $p->payrollRun?->run_code ?? '',
                    $p->employee?->employee_code ?? '',
                    $p->employee?->full_name ?? '',
                    (float) $p->base_salary,
                    (float) $p->allowances,
                    (float) $p->overtime_pay,
                    (float) $p->gross_pay,
                    (float) $p->tax_amount,
                    (float) $p->statutory_nssf,
                    (float) $p->other_deductions,
                    (float) $p->net_pay,
                    $p->currency,
                ])->all();
            $binary = SimpleXlsxExporter::build('Payroll', $headers, $rows);
            $filename = 'payroll_' . now()->format('Ymd') . '.xlsx';
        } else {
            return response()->json(['message' => __('messages.crud.not_found')], 404);
        }

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    // ── Task 59b: Multi-Select Bulk Approvals ─────────────────────────────

    public function bulkDecide(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:leave,overtime,timesheet,expense'],
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
            'decision' => ['required', 'in:approved,rejected'],
        ]);

        $user = $request->user();
        $myEmpId = $user->employee?->id;
        $updated = 0;

        DB::transaction(function () use ($validated, $user, $myEmpId, &$updated) {
            $decision = $validated['decision'];
            $ids = $validated['ids'];

            if ($validated['type'] === 'leave') {
                $items = LeaveRequest::whereIn('id', $ids)
                    ->whereIn('status', ['pending_manager', 'pending_hr'])
                    ->get();

                foreach ($items as $req) {
                    if ($myEmpId && $req->employee_id === $myEmpId) {
                        continue;
                    }
                    $req->update([
                        'status' => $decision,
                        'decided_by' => $user->id,
                        'decided_at' => now(),
                    ]);
                    $bal = LeaveBalance::where('employee_id', $req->employee_id)
                        ->where('leave_type_id', $req->leave_type_id)
                        ->where('year', Carbon::parse($req->start_date)->year)
                        ->first();
                    if ($bal) {
                        $bal->decrement('pending_days', min((float) $bal->pending_days, (float) $req->total_days));
                        if ($decision === 'approved') {
                            $bal->increment('used_days', (float) $req->total_days);
                        }
                    }
                    $updated++;
                }
            } elseif ($validated['type'] === 'overtime') {
                $items = OvertimeRequest::whereIn('id', $ids)->where('status', 'pending')->get();
                foreach ($items as $ot) {
                    if ($myEmpId && $ot->employee_id === $myEmpId) {
                        continue;
                    }
                    $ot->update(['status' => $decision, 'approved_by' => $user->id]);
                    $updated++;
                }
            } elseif ($validated['type'] === 'timesheet') {
                $items = Timesheet::whereIn('id', $ids)->where('status', 'submitted')->get();
                foreach ($items as $ts) {
                    if ($myEmpId && $ts->employee_id === $myEmpId) {
                        continue;
                    }
                    $ts->update(['status' => $decision, 'approved_by' => $user->id]);
                    $updated++;
                }
            } elseif ($validated['type'] === 'expense') {
                $items = ExpenseClaim::whereIn('id', $ids)->where('status', 'pending')->get();
                foreach ($items as $ex) {
                    if ($myEmpId && $ex->employee_id === $myEmpId) {
                        continue;
                    }
                    $ex->update(['status' => $decision, 'approved_by' => $user->id]);
                    $updated++;
                }
            }
        });

        AuditLogService::record('bulk_decided', $validated['type'], null, [
            'decision' => $validated['decision'],
            'updated_count' => $updated,
        ]);

        return response()->json([
            'message' => __('messages.crud.updated'),
            'updated_count' => $updated,
        ]);
    }
}
