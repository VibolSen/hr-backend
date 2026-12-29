<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BenefitEnrollment;
use App\Models\BenefitPlan;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeeSalary;
use App\Models\ExpenseClaim;
use App\Models\HrSystemSetting;
use App\Models\MeritProposal;
use App\Models\OvertimeRequest;
use App\Models\PayrollCountryProfile;
use App\Models\PayrollGroup;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryReviewCycle;
use App\Models\SalaryStructure;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PayrollController extends Controller
{
    public function structures(): JsonResponse
    {
        return response()->json(['data' => SalaryStructure::orderBy('code')->get()]);
    }

    public function storeStructure(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:salary_structures,code'],
            'name_en' => ['required', 'string', 'max:150'],
            'name_km' => ['nullable', 'string', 'max:150'],
            'currency' => ['nullable', 'string', 'max:10'],
            'base_salary' => ['required', 'numeric', 'min:0'],
            'allowances' => ['nullable', 'array'],
            'deductions' => ['nullable', 'array'],
            'tax_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'nssf_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:20'],
        ]);

        $structure = SalaryStructure::create($validated);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $structure], 201);
    }

    public function runs(): JsonResponse
    {
        return response()->json([
            'data' => PayrollRun::withCount('payslips')->orderByDesc('year')->orderByDesc('month')->get(),
        ]);
    }

    public function processRun(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        $year = $validated['year'];
        $month = $validated['month'];
        $runCode = sprintf('PR-%04d-%02d', $year, $month);

        $run = DB::transaction(function () use ($year, $month, $runCode, $request) {
            $run = PayrollRun::updateOrCreate(
                ['year' => $year, 'month' => $month],
                [
                    'run_code' => $runCode,
                    'status' => 'processed',
                    'processed_by' => $request->user()->id,
                    'processed_at' => now(),
                ]
            );

            $hrSettings = HrSystemSetting::current();
            $employees = Employee::where('employment_status', 'active')->get();
            $totalGross = 0;
            $totalDeductions = 0;
            $totalNet = 0;

            foreach ($employees as $emp) {
                $sal = EmployeeSalary::with('structure')->where('employee_id', $emp->id)->first();
                $base = $sal ? (float) $sal->base_salary : 1200.00;
                $allowances = $sal ? (float) $sal->monthly_allowances : 150.00;
                $otherDeductions = $sal ? (float) $sal->monthly_deductions : 0.00;
                $taxRate = $sal?->structure ? (float) $sal->structure->tax_rate_percent : (float) $hrSettings->default_tax_rate_percent;
                $nssfRate = $sal?->structure ? (float) $sal->structure->nssf_rate_percent : (float) $hrSettings->default_nssf_rate_percent;

                $approvedOtHours = (float) OvertimeRequest::where('employee_id', $emp->id)
                    ->where('status', 'approved')
                    ->whereYear('work_date', $year)
                    ->whereMonth('work_date', $month)
                    ->sum('hours');

                $hourlyRate = $base / 176;
                $otMult = (float) $hrSettings->overtime_weekday_multiplier;
                $overtimePay = round($approvedOtHours * $hourlyRate * $otMult, 2);

                $gross = round($base + $allowances + $overtimePay, 2);
                $tax = round($gross * ($taxRate / 100), 2);
                $nssf = round($gross * ($nssfRate / 100), 2);

                // Auto-deduct active approved employee loans/salary advances with row locks
                $runYm = sprintf('%04d-%02d', $year, $month);
                PayrollRun::where('id', $run->id)->lockForUpdate()->first();
                $existingPayslip = Payslip::where('payroll_run_id', $run->id)
                    ->where('employee_id', $emp->id)
                    ->lockForUpdate()
                    ->first();
                $loanDeduction = (float) ($existingPayslip?->breakdown['loan_deduction'] ?? 0);

                if (! $existingPayslip) {
                    $activeLoans = EmployeeLoan::where('employee_id', $emp->id)
                        ->where('status', 'approved')
                        ->where('remaining_balance', '>', 0)
                        ->where('start_month', '<=', $runYm)
                        ->orderBy('id')
                        ->lockForUpdate()
                        ->get();

                    foreach ($activeLoans as $loan) {
                        $availableNet = round(max(0, $gross - $tax - $nssf - $otherDeductions - $loanDeduction), 2);
                        $installment = round(min((float) $loan->installment_amount, (float) $loan->remaining_balance, $availableNet), 2);
                        if ($installment <= 0) {
                            continue;
                        }
                        $loanDeduction = round($loanDeduction + $installment, 2);
                        $newBalance = round(max(0, (float) $loan->remaining_balance - $installment), 2);
                        $loan->update([
                            'remaining_balance' => $newBalance,
                            'status' => $newBalance <= 0 ? 'repaid' : 'approved',
                        ]);
                    }
                }

                $totalOtherDeductions = round($otherDeductions + $loanDeduction, 2);
                $deductions = round($tax + $nssf + $totalOtherDeductions, 2);
                $net = round(max(0, $gross - $deductions), 2);

                Payslip::updateOrCreate(
                    ['payroll_run_id' => $run->id, 'employee_id' => $emp->id],
                    [
                        'base_salary' => $base,
                        'allowances' => $allowances,
                        'overtime_pay' => $overtimePay,
                        'bonuses' => 0,
                        'gross_pay' => $gross,
                        'tax_amount' => $tax,
                        'statutory_nssf' => $nssf,
                        'other_deductions' => $totalOtherDeductions,
                        'net_pay' => $net,
                        'currency' => $sal?->currency ?? 'USD',
                        'breakdown' => [
                            'tax_rate_percent' => $taxRate,
                            'nssf_rate_percent' => $nssfRate,
                            'overtime_hours' => $approvedOtHours,
                            'overtime_multiplier' => $otMult,
                            'loan_deduction' => $loanDeduction,
                            'usd_to_khr_rate' => (float) $hrSettings->usd_to_khr_rate,
                            'net_pay_khr' => round($net * (float) $hrSettings->usd_to_khr_rate),
                        ],
                        'status' => 'issued',
                    ]
                );

                $totalGross += $gross;
                $totalDeductions += $deductions;
                $totalNet += $net;
            }

            $run->update([
                'total_gross' => $totalGross,
                'total_deductions' => $totalDeductions,
                'total_net' => $totalNet,
                'employee_count' => $employees->count(),
            ]);

            AuditLogService::record('processed', $run, null, $run->toArray());

            return $run;
        });

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $run->load('payslips.employee:id,employee_code,first_name,last_name,khmer_name'),
        ], 201);
    }

    public function payslips(Request $request): JsonResponse
    {
        $user = $request->user();
        $canManage = $user->hasPermission('payroll.manage');

        if (! $canManage && ! $user->employee) {
            return response()->json(['data' => []]);
        }

        $query = Payslip::with([
            'payrollRun:id,run_code,year,month,status',
            'employee:id,employee_code,first_name,last_name,khmer_name,job_title',
        ]);

        if (! $canManage || $request->boolean('mine')) {
            if (! $user->employee) {
                return response()->json(['data' => [], 'current_page' => 1, 'last_page' => 1, 'total' => 0, 'per_page' => 20]);
            }
            $query->where('employee_id', $user->employee->id);
        }
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }
        if ($search = $request->string('search')->trim()->toString()) {
            $query->whereHas('employee', function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('created_at')->paginate($perPage));
    }

    // Compensation Reviews, Benefits & Expenses (Task 16)
    public function reviewCycles(): JsonResponse
    {
        return response()->json([
            'data' => SalaryReviewCycle::with('proposals.employee:id,employee_code,first_name,last_name,khmer_name,job_title')->orderByDesc('year')->get(),
        ]);
    }

    public function storeProposal(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'salary_review_cycle_id' => ['required', 'integer', 'exists:salary_review_cycles,id'],
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'current_salary' => ['required', 'numeric', 'min:0'],
            'proposed_salary' => ['required', 'numeric', 'min:0'],
            'justification' => ['nullable', 'string'],
        ]);

        $increase = $validated['current_salary'] > 0
            ? round((($validated['proposed_salary'] - $validated['current_salary']) / $validated['current_salary']) * 100, 2)
            : 0;

        $proposal = MeritProposal::create([
            ...$validated,
            'increase_percent' => $increase,
            'proposed_by' => $request->user()->id,
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $proposal->load('employee')], 201);
    }

    public function decideProposal(Request $request, MeritProposal $meritProposal): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:approved,rejected']]);
        $meritProposal->update([
            'status' => $validated['status'],
            'reviewed_by' => $request->user()->id,
        ]);

        if ($validated['status'] === 'approved') {
            EmployeeSalary::updateOrCreate(
                ['employee_id' => $meritProposal->employee_id],
                ['base_salary' => $meritProposal->proposed_salary, 'effective_date' => today()]
            );
        }

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $meritProposal->fresh()]);
    }

    public function benefitPlans(Request $request): JsonResponse
    {
        $empId = $request->user()?->employee?->id;
        $plans = BenefitPlan::withCount('enrollments')->orderBy('code')->get();
        $enrolledIds = $empId
            ? BenefitEnrollment::where('employee_id', $empId)->where('status', 'active')->pluck('benefit_plan_id')->all()
            : [];

        return response()->json([
            'data' => $plans->map(fn ($p) => [...$p->toArray(), 'enrolled' => in_array($p->id, $enrolledIds, true)]),
        ]);
    }

    public function enrollBenefit(Request $request, BenefitPlan $benefitPlan): JsonResponse
    {
        $emp = $request->user()?->employee;
        if (! $emp) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $enrollment = BenefitEnrollment::updateOrCreate(
            ['benefit_plan_id' => $benefitPlan->id, 'employee_id' => $emp->id],
            ['enrolled_at' => today(), 'status' => 'active']
        );

        return response()->json(['message' => __('messages.crud.created'), 'data' => $enrollment], 201);
    }

    public function expenses(Request $request): JsonResponse
    {
        $user = $request->user();
        $canViewAll = $user->hasPermission('leave.approve') || $user->hasPermission('payroll.manage');
        $query = ExpenseClaim::with('employee:id,employee_code,first_name,last_name,khmer_name');

        if (! $canViewAll || $request->boolean('mine')) {
            if (! $user->employee) {
                return response()->json(['data' => []]);
            }
            $query->where('employee_id', $user->employee->id);
        }

        return response()->json(['data' => $query->orderByDesc('created_at')->get()]);
    }

    public function storeExpense(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'in:travel,meals,equipment,training,software,other'],
            'expense_date' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'currency' => ['nullable', 'string', 'max:10'],
            'merchant' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'receipt' => ['nullable', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:10240'],
        ]);

        $emp = $request->user()?->employee;
        if (! $emp) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $receiptPath = null;
        if ($request->hasFile('receipt')) {
            $disk = config('filesystems.default', 'minio');
            $receiptPath = $request->file('receipt')->store("expenses/{$emp->id}", $disk);
        }

        $claim = ExpenseClaim::create([
            'claim_number' => 'EXP-'.strtoupper(Str::random(6)),
            'employee_id' => $emp->id,
            'category' => $validated['category'],
            'expense_date' => $validated['expense_date'],
            'amount' => $validated['amount'],
            'currency' => $validated['currency'] ?? 'USD',
            'merchant' => $validated['merchant'] ?? null,
            'description' => $validated['description'] ?? null,
            'receipt_path' => $receiptPath,
            'status' => 'pending',
        ]);

        AuditLogService::record('created', $claim, null, $claim->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $claim], 201);
    }

    public function decideExpense(Request $request, ExpenseClaim $expenseClaim): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:approved,rejected,reimbursed']]);
        $expenseClaim->update([
            'status' => $validated['status'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'reimbursed_at' => $validated['status'] === 'reimbursed' ? now() : $expenseClaim->reimbursed_at,
        ]);

        AuditLogService::record($validated['status'], $expenseClaim, null, $expenseClaim->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $expenseClaim->fresh()]);
    }

    // Task 32: Printable / PDF-ready Bilingual Payslip
    public function printPayslip(Request $request, Payslip $payslip): Response|JsonResponse
    {
        $user = $request->user();
        $isOwner = $user->employee && $payslip->employee_id === $user->employee->id;
        if (! $isOwner && ! $user->hasPermission('payroll.manage')) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        $payslip->load(['employee.department', 'payrollRun']);
        $emp = $payslip->employee;
        $run = $payslip->payrollRun;
        $isKm = app()->getLocale() === 'km';
        $title = $isKm ? 'បង្កាន់ដៃប្រាក់បៀវត្ស (Payslip)' : 'Employee Payslip';
        $period = $run ? sprintf('%04d-%02d (%s)', $run->year, $run->month, $run->run_code) : '-';
        $empName = e($emp?->full_name ?? 'Employee');
        $empKhmer = e($emp?->khmer_name ?? '');
        $empCode = e($emp?->employee_code ?? '-');
        $dept = e($emp?->department?->name ?? '-');
        $job = e($emp?->job_title ?? '-');
        $cur = e($payslip->currency ?? 'USD');

        $html = <<<HTML
<!doctype html>
<html lang="{$request->getLocale()}">
<head>
<meta charset="utf-8" />
<title>{$title} - {$empCode}</title>
<style>
  body { font-family: system-ui, -apple-system, 'Noto Sans Khmer', sans-serif; color: #0f172a; margin: 32px; }
  .card { max-width: 720px; margin: 0 auto; border: 1px solid #cbd5e1; border-radius: 16px; padding: 28px; }
  .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #2563eb; padding-bottom: 16px; margin-bottom: 20px; }
  h1 { margin: 0; font-size: 20px; color: #1e3a8a; }
  .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; font-size: 13px; margin-bottom: 20px; }
  table { width: 100%; border-collapse: collapse; font-size: 13px; }
  th, td { padding: 10px 12px; border-bottom: 1px solid #e2e8f0; text-align: left; }
  th:last-child, td:last-child { text-align: right; font-family: monospace; }
  .net { background: #eff6ff; font-weight: 700; font-size: 15px; color: #1d4ed8; }
  @media print { .no-print { display: none; } body { margin: 0; } .card { border: none; } }
</style>
</head>
<body>
<div class="card">
  <div class="header">
    <div>
      <h1>HRM System — {$title}</h1>
      <div style="font-size:12px;color:#64748b;">Period: {$period}</div>
    </div>
    <button class="no-print" onclick="window.print()" style="padding:8px 14px;background:#2563eb;color:#fff;border:none;border-radius:8px;cursor:pointer;font-weight:600;">Print / Save PDF</button>
  </div>
  <div class="meta">
    <div><strong>Employee:</strong> {$empName} {$empKhmer}</div>
    <div><strong>Code:</strong> {$empCode}</div>
    <div><strong>Department:</strong> {$dept}</div>
    <div><strong>Job Title:</strong> {$job}</div>
  </div>
  <table>
    <thead><tr><th>Earnings & Deductions</th><th>Amount ({$cur})</th></tr></thead>
    <tbody>
      <tr><td>Base Salary</td><td>{$payslip->base_salary}</td></tr>
      <tr><td>Allowances</td><td>{$payslip->allowances}</td></tr>
      <tr><td>Overtime Pay</td><td>{$payslip->overtime_pay}</td></tr>
      <tr><td><strong>Gross Pay</strong></td><td><strong>{$payslip->gross_pay}</strong></td></tr>
      <tr><td>Tax on Salary (GDT)</td><td>-{$payslip->tax_amount}</td></tr>
      <tr><td>Statutory NSSF</td><td>-{$payslip->statutory_nssf}</td></tr>
      <tr><td>Other &amp; Loan Deductions</td><td>-{$payslip->other_deductions}</td></tr>
      <tr class="net"><td>Net Pay</td><td>{$payslip->net_pay} {$cur}</td></tr>
    </tbody>
  </table>
</div>
</body>
</html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    // Task 39: Cambodia Statutory (GDT Tax on Salary, NSSF) & Bank Transfer CSV Exports
    public function exportStatutory(PayrollRun $payrollRun, string $type): Response|JsonResponse
    {
        if (! in_array($type, ['gdt', 'nssf', 'bank-transfer'], true)) {
            return response()->json(['message' => __('messages.crud.not_found')], 404);
        }

        $csvSafe = static function (?string $val): string {
            $str = (string) ($val ?? '');
            if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                $str = "'".$str;
            }

            return '"'.str_replace('"', '""', $str).'"';
        };

        $payslips = $payrollRun->payslips()->with('employee.department')->get();
        $lines = [];

        if ($type === 'gdt') {
            $lines[] = 'employee_code,full_name,khmer_name,national_id,gross_salary_usd,taxable_salary_usd,tax_on_salary_usd,period';
            foreach ($payslips as $p) {
                $e = $p->employee;
                $lines[] = implode(',', [
                    $csvSafe($e?->employee_code),
                    $csvSafe($e?->full_name),
                    $csvSafe($e?->khmer_name),
                    $csvSafe($e?->national_id),
                    $p->gross_pay,
                    $p->gross_pay,
                    $p->tax_amount,
                    sprintf('%04d-%02d', $payrollRun->year, $payrollRun->month),
                ]);
            }
        } elseif ($type === 'nssf') {
            $lines[] = 'employee_code,full_name,khmer_name,gross_pay_usd,nssf_contribution_usd,period';
            foreach ($payslips as $p) {
                $e = $p->employee;
                $lines[] = implode(',', [
                    $csvSafe($e?->employee_code),
                    $csvSafe($e?->full_name),
                    $csvSafe($e?->khmer_name),
                    $p->gross_pay,
                    $p->statutory_nssf,
                    sprintf('%04d-%02d', $payrollRun->year, $payrollRun->month),
                ]);
            }
        } else {
            $lines[] = 'beneficiary_code,beneficiary_name,currency,net_amount,reference,bank_format';
            foreach ($payslips as $p) {
                $e = $p->employee;
                $lines[] = implode(',', [
                    $csvSafe($e?->employee_code),
                    $csvSafe($e?->full_name),
                    $csvSafe($p->currency ?? 'USD'),
                    $p->net_pay,
                    $csvSafe($payrollRun->run_code),
                    'ABA_ACLEDA_BATCH',
                ]);
            }
        }

        $filename = "{$payrollRun->run_code}_{$type}.csv";

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    // Task 46: Global Payroll Country Profiles, Payroll Groups & Annual YTD Tax Certificate
    public function countryProfiles(): JsonResponse
    {
        if (PayrollCountryProfile::count() === 0) {
            PayrollCountryProfile::insert([
                [
                    'code' => 'KH',
                    'name_en' => 'Cambodia (GDT / NSSF)',
                    'name_km' => 'កម្ពុជា (ពន្ធដារ / ប.ស.ស)',
                    'currency' => 'USD',
                    'tax_slabs_json' => json_encode([['up_to' => 375, 'rate' => 0], ['up_to' => 500, 'rate' => 5], ['up_to' => 2125, 'rate' => 10], ['up_to' => 3125, 'rate' => 15], ['above' => 3125, 'rate' => 20]]),
                    'statutory_rules_json' => json_encode(['nssf_pension_employee_pct' => 2.0, 'nssf_pension_employer_pct' => 2.0, 'nssf_health_employer_pct' => 2.6]),
                    'is_default' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'code' => 'SG',
                    'name_en' => 'Singapore (IRAS / CPF)',
                    'name_km' => 'សិង្ហបុរី (IRAS / CPF)',
                    'currency' => 'SGD',
                    'tax_slabs_json' => json_encode([['up_to' => 20000, 'rate' => 0], ['up_to' => 30000, 'rate' => 2], ['up_to' => 40000, 'rate' => 3.5]]),
                    'statutory_rules_json' => json_encode(['cpf_employee_pct' => 20.0, 'cpf_employer_pct' => 17.0]),
                    'is_default' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'code' => 'AE',
                    'name_en' => 'UAE (WPS / GOSI)',
                    'name_km' => 'អេមីរ៉ាតអារ៉ាប់រួម (WPS)',
                    'currency' => 'AED',
                    'tax_slabs_json' => json_encode([['above' => 0, 'rate' => 0]]),
                    'statutory_rules_json' => json_encode(['wps_enabled' => true, 'gratuity_days_per_year' => 21]),
                    'is_default' => false,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        return response()->json([
            'countries' => PayrollCountryProfile::orderByDesc('is_default')->orderBy('code')->get(),
            'groups' => PayrollGroup::with('countryProfile:id,code,name_en,name_km,currency')->orderBy('code')->get(),
        ]);
    }

    public function storeCountryProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10', 'unique:payroll_country_profiles,code'],
            'name_en' => ['required', 'string', 'max:120'],
            'name_km' => ['nullable', 'string', 'max:120'],
            'currency' => ['required', 'string', 'max:10'],
            'tax_slabs_json' => ['nullable', 'array'],
            'statutory_rules_json' => ['nullable', 'array'],
        ]);

        $profile = PayrollCountryProfile::create($validated);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $profile], 201);
    }

    public function storePayrollGroup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:payroll_groups,code'],
            'name' => ['required', 'string', 'max:120'],
            'country_profile_id' => ['nullable', 'integer', 'exists:payroll_country_profiles,id'],
            'pay_frequency' => ['required', 'in:monthly,biweekly,weekly'],
            'pay_day' => ['required', 'integer', 'min:1', 'max:31'],
        ]);

        $group = PayrollGroup::create($validated);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $group->load('countryProfile')], 201);
    }

    public function ytdCertificate(Request $request): JsonResponse
    {
        $user = $request->user();
        $year = $request->integer('year', (int) now()->format('Y'));
        $empId = ($user->hasPermission('payroll.manage') && $request->integer('employee_id'))
            ? $request->integer('employee_id')
            : $user->employee?->id;

        if (! $empId) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $employee = Employee::with('department:id,name')->findOrFail($empId);
        $payslips = Payslip::where('employee_id', $empId)
            ->whereHas('payrollRun', fn ($q) => $q->where('year', $year))
            ->get();

        return response()->json([
            'year' => $year,
            'employee' => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'full_name' => $employee->full_name,
                'khmer_name' => $employee->khmer_name,
                'department' => $employee->department?->name,
            ],
            'payslip_count' => $payslips->count(),
            'ytd_gross' => round((float) $payslips->sum('gross_pay'), 2),
            'ytd_tax' => round((float) $payslips->sum('tax_amount'), 2),
            'ytd_nssf' => round((float) $payslips->sum('statutory_nssf'), 2),
            'ytd_net' => round((float) $payslips->sum('net_pay'), 2),
            'currency' => $payslips->first()?->currency ?? 'USD',
        ]);
    }
}
