<?php

namespace Database\Seeders;

use App\Models\AppNotification;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\EmployeeLoan;
use App\Models\User;
use Illuminate\Database\Seeder;

class ContractsLoansSeeder extends Seeder
{
    public function run(): void
    {
        $employees = Employee::all();

        foreach ($employees as $idx => $emp) {
            $isFdc = $idx % 2 === 1;
            EmployeeContract::firstOrCreate(
                ['contract_number' => sprintf('CTR-2026-%04d', $idx + 1)],
                [
                    'employee_id' => $emp->id,
                    'contract_type' => $isFdc ? 'fdc' : 'udc',
                    'start_date' => $emp->hire_date ?? now()->subYear()->toDateString(),
                    'end_date' => $isFdc ? now()->addDays(25)->toDateString() : null,
                    'probation_end_date' => $isFdc ? now()->subMonths(6)->toDateString() : null,
                    'base_salary' => $idx === 0 ? 3200 : ($idx === 1 ? 1900 : ($idx === 2 ? 2200 : 1250)),
                    'currency' => 'USD',
                    'status' => 'active',
                    'notes' => $isFdc ? 'Fixed Duration Contract (Cambodia Labor Law Art. 67)' : 'Unspecified Duration Contract (Permanent)',
                ]
            );
        }

        $staff = Employee::where('employee_code', 'EMP-004')->first() ?? $employees->last();
        if ($staff) {
            EmployeeLoan::firstOrCreate(
                ['loan_number' => 'LN-2026-0001'],
                [
                    'employee_id' => $staff->id,
                    'loan_type' => 'salary_advance',
                    'principal_amount' => 300.00,
                    'installment_amount' => 100.00,
                    'remaining_balance' => 300.00,
                    'currency' => 'USD',
                    'start_month' => now()->format('Y-m'),
                    'reason' => 'Medical & family support advance',
                    'status' => 'approved',
                    'approved_by' => User::where('email', 'admin@hrm.local')->value('id'),
                    'approved_at' => now(),
                ]
            );
        }

        // Seed actionable in-app notifications for demo users if none exist
        foreach (User::all() as $user) {
            if (AppNotification::where('user_id', $user->id)->count() === 0) {
                AppNotification::create([
                    'user_id' => $user->id,
                    'channel' => 'in_app',
                    'title_en' => 'Welcome to HRM System',
                    'title_km' => 'សូមស្វាគមន៍មកកាន់ប្រព័ន្ធគ្រប់គ្រងធនធានមនុស្ស',
                    'body_en' => 'Check your pending approvals, contracts, and payslips from the dashboard.',
                    'body_km' => 'ពិនិត្យមើលសំណើរង់ចាំអនុម័ត កិច្ចសន្យា និងប័ណ្ណបើកប្រាក់ខែរបស់អ្នក។',
                    'action_url' => '/dashboard',
                ]);
            }
        }
    }
}
