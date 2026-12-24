<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BenefitEnrollment;
use App\Models\BenefitPlan;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\ExpenseClaim;
use App\Models\MeritProposal;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\SalaryReviewCycle;
use App\Models\SalaryStructure;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

            $employees = Employee::where('employment_status', 'active')->get();
            $totalGross = 0;
            $totalDeductions = 0;
            $totalNet = 0;

            foreach ($employees as $emp) {
                $sal = EmployeeSalary::with('structure')->where('employee_id', $emp->id)->first();
                $base = $sal ? (float) $sal->base_salary : 1200.00;
                $allowances = $sal ? (float) $sal->monthly_allowances : 150.00;
                $otherDeductions = $sal ? (float) $sal->monthly_deductions : 0.00;
                $taxRate = $sal?->structure ? (float) $sal->structure->tax_rate_percent : 10.0;
                $nssfRate = $sal?->structure ? (float) $sal->structure->nssf_rate_percent : 2.0;

                $approvedOtHours = (float) OvertimeRequest::where('employee_id', $emp->id)
                    ->where('status', 'approved')
                    ->whereYear('work_date', $year)
                    ->whereMonth('work_date', $month)
                    ->sum('hours');

                $hourlyRate = $base / 176;
                $overtimePay = round($approvedOtHours * $hourlyRate * 1.5, 2);

                $gross = round($base + $allowances + $overtimePay, 2);
                $tax = round($gross * ($taxRate / 100), 2);
                $nssf = round($gross * ($nssfRate / 100), 2);
                $deductions = round($tax + $nssf + $otherDeductions, 2);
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
                        'other_deductions' => $otherDeductions,
                        'net_pay' => $net,
                        'currency' => $sal?->currency ?? 'USD',
                        'breakdown' => [
                            'tax_rate_percent' => $taxRate,
                            'nssf_rate_percent' => $nssfRate,
                            'overtime_hours' => $approvedOtHours,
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
}
