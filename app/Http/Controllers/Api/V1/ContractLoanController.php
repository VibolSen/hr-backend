<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AppNotification;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeeLoan;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContractLoanController extends Controller
{
    // ── Employee Contracts & Probation (Cambodia FDC / UDC) ───────────────

    public function contracts(Request $request): JsonResponse
    {
        $user = $request->user();
        $canManage = $user->hasPermission('employees.manage');

        $query = EmployeeContract::with('employee:id,employee_code,first_name,last_name,khmer_name,job_title')
            ->orderByDesc('start_date');

        if (! $canManage) {
            if (! $user->employee) {
                return response()->json(['data' => [], 'expiring_count' => 0]);
            }
            $query->where('employee_id', $user->employee->id);
        }

        $items = $query->get();

        return response()->json([
            'data' => $items,
            'expiring_count' => $items->where('is_expiring_soon', true)->count(),
        ]);
    }

    public function storeContract(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'contract_number' => ['nullable', 'string', 'max:50', 'unique:employee_contracts,contract_number'],
            'contract_type' => ['required', 'in:fdc,udc,probation,internship,consultant'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'probation_end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'base_salary' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:10'],
            'status' => ['nullable', 'in:active,renewed,expired,terminated'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if (empty($validated['contract_number'])) {
            $nextNum = ((int) EmployeeContract::max('id')) + 1;
            $candidate = 'CTR-' . now()->format('Y') . '-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            if (EmployeeContract::where('contract_number', $candidate)->exists()) {
                $candidate .= '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
            }
            $validated['contract_number'] = $candidate;
        }

        $contract = EmployeeContract::create([
            ...$validated,
            'currency' => $validated['currency'] ?? 'USD',
            'status' => $validated['status'] ?? 'active',
        ]);

        AuditLogService::record('created', $contract, null, $contract->toArray());

        $emp = Employee::find($contract->employee_id);
        if ($emp?->user_id) {
            AppNotification::create([
                'user_id' => $emp->user_id,
                'channel' => 'in_app',
                'title_en' => 'Employment Contract Added',
                'title_km' => 'បានបន្ថែមកិច្ចសន្យាការងារ',
                'body_en' => "Contract {$contract->contract_number} (" . strtoupper($contract->contract_type) . ') is now active.',
                'body_km' => "កិច្ចសន្យា {$contract->contract_number} (" . strtoupper($contract->contract_type) . ') ត្រូវបានបង្កើត។',
                'action_url' => '/lifecycle',
            ]);
        }

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $contract->load('employee:id,employee_code,first_name,last_name,khmer_name,job_title'),
        ], 201);
    }

    public function updateContract(Request $request, EmployeeContract $employeeContract): JsonResponse
    {
        $effectiveStart = $request->input('start_date') ?? $employeeContract->start_date?->toDateString();

        $validated = $request->validate([
            'contract_type' => ['sometimes', 'in:fdc,udc,probation,internship,consultant'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => array_filter(['nullable', 'date', $effectiveStart ? 'after_or_equal:' . $effectiveStart : null]),
            'probation_end_date' => array_filter(['nullable', 'date', $effectiveStart ? 'after_or_equal:' . $effectiveStart : null]),
            'base_salary' => ['sometimes', 'numeric', 'min:0'],
            'currency' => ['sometimes', 'string', 'max:10'],
            'status' => ['sometimes', 'in:active,renewed,expired,terminated'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $old = $employeeContract->toArray();
        $employeeContract->update($validated);
        AuditLogService::record('updated', $employeeContract, $old, $employeeContract->fresh()->toArray());

        return response()->json([
            'message' => __('messages.crud.updated'),
            'data' => $employeeContract->fresh()->load('employee:id,employee_code,first_name,last_name,khmer_name,job_title'),
        ]);
    }

    public function destroyContract(EmployeeContract $employeeContract): JsonResponse
    {
        $old = $employeeContract->toArray();
        $employeeContract->delete();
        AuditLogService::record('deleted', 'EmployeeContract', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    // ── Salary Advances & Employee Loans (Auto-Deducted in Payroll) ───────

    public function loans(Request $request): JsonResponse
    {
        $user = $request->user();
        $canManagePayroll = $user->hasPermission('payroll.manage');
        $canApprove = $user->hasPermission('leave.approve');

        $query = EmployeeLoan::with([
            'employee:id,employee_code,first_name,last_name,khmer_name,job_title,manager_id',
            'approver:id,name',
        ])->orderByDesc('created_at');

        if (! $canManagePayroll) {
            if (! $user->employee) {
                return response()->json(['data' => []]);
            }
            $empId = $user->employee->id;
            if ($canApprove) {
                $query->where(function ($q) use ($empId) {
                    $q->where('employee_id', $empId)
                        ->orWhereHas('employee', fn ($e) => $e->where('manager_id', $empId));
                });
            } else {
                $query->where('employee_id', $empId);
            }
        }

        return response()->json(['data' => $query->get()]);
    }

    public function storeLoan(Request $request): JsonResponse
    {
        $user = $request->user();
        $canManage = $user->hasPermission('payroll.manage');

        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'loan_type' => ['required', 'in:salary_advance,personal_loan,emergency_loan'],
            'principal_amount' => ['required', 'numeric', 'min:10', 'max:100000'],
            'installment_amount' => ['required', 'numeric', 'min:5', 'lte:principal_amount'],
            'currency' => ['nullable', 'string', 'max:10'],
            'start_month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $employeeId = ($canManage && ! empty($validated['employee_id']))
            ? (int) $validated['employee_id']
            : $user->employee?->id;

        if (! $employeeId) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $nextNum = ((int) EmployeeLoan::max('id')) + 1;
        $loanNumber = 'LN-' . now()->format('Y') . '-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
        if (EmployeeLoan::where('loan_number', $loanNumber)->exists()) {
            $loanNumber .= '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
        }

        $loan = EmployeeLoan::create([
            'employee_id' => $employeeId,
            'loan_number' => $loanNumber,
            'loan_type' => $validated['loan_type'],
            'principal_amount' => $validated['principal_amount'],
            'installment_amount' => $validated['installment_amount'],
            'remaining_balance' => $validated['principal_amount'],
            'currency' => $validated['currency'] ?? 'USD',
            'start_month' => $validated['start_month'] ?? now()->format('Y-m'),
            'reason' => $validated['reason'] ?? null,
            'status' => 'pending',
        ]);

        AuditLogService::record('created', $loan, null, $loan->toArray());

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $loan->load('employee:id,employee_code,first_name,last_name,khmer_name,job_title'),
        ], 201);
    }

    public function decideLoan(Request $request, EmployeeLoan $employeeLoan): JsonResponse
    {
        $user = $request->user();
        $canManagePayroll = $user->hasPermission('payroll.manage');

        // Prevent self-approval
        if ($user->employee && $employeeLoan->employee_id === $user->employee->id) {
            return response()->json(['message' => __('messages.auth.forbidden')], 403);
        }

        // Managers without payroll.manage can only decide loans for their direct reports
        if (! $canManagePayroll) {
            $employeeLoan->loadMissing('employee:id,manager_id');
            if (! $user->employee || $employeeLoan->employee?->manager_id !== $user->employee->id) {
                return response()->json(['message' => __('messages.auth.forbidden')], 403);
            }
        }

        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
        ]);

        if ($employeeLoan->status !== 'pending') {
            return response()->json(['message' => __('messages.crud.validation_failed')], 422);
        }

        $old = $employeeLoan->toArray();
        $employeeLoan->update([
            'status' => $validated['status'],
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        AuditLogService::record('decided', $employeeLoan, $old, $employeeLoan->fresh()->toArray());

        $emp = Employee::find($employeeLoan->employee_id);
        if ($emp?->user_id) {
            $approved = $validated['status'] === 'approved';
            AppNotification::create([
                'user_id' => $emp->user_id,
                'channel' => 'in_app',
                'title_en' => $approved ? 'Loan / Advance Approved' : 'Loan / Advance Rejected',
                'title_km' => $approved ? 'ប្រាក់កម្ចី/បុរេប្រទានត្រូវបានអនុម័ត' : 'ប្រាក់កម្ចី/បុរេប្រទានត្រូវបានបដិសេធ',
                'body_en' => "{$employeeLoan->loan_number} (\${$employeeLoan->principal_amount}) was {$validated['status']}.",
                'body_km' => "{$employeeLoan->loan_number} (\${$employeeLoan->principal_amount}) ត្រូវបាន" . ($approved ? 'អនុម័ត។' : 'បដិសេធ។'),
                'action_url' => '/payroll',
            ]);
        }

        return response()->json([
            'message' => __('messages.crud.updated'),
            'data' => $employeeLoan->fresh()->load('employee:id,employee_code,first_name,last_name,khmer_name,job_title'),
        ]);
    }

    public function destroyLoan(Request $request, EmployeeLoan $employeeLoan): JsonResponse
    {
        $user = $request->user();
        $canManage = $user->hasPermission('payroll.manage');
        if (! $canManage) {
            abort_unless(
                $user->employee && $employeeLoan->employee_id === $user->employee->id && $employeeLoan->status === 'pending',
                403
            );
        }

        $old = $employeeLoan->toArray();
        $employeeLoan->delete();
        AuditLogService::record('deleted', 'EmployeeLoan', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }
}
