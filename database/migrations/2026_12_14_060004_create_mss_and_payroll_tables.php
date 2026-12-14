<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('initiated_by')->constrained('users')->cascadeOnDelete();
            $table->string('change_type', 40); // promotion, transfer, salary_adjustment
            $table->json('proposed_changes');
            $table->date('effective_date');
            $table->text('justification')->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('salary_structures', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name_en', 150);
            $table->string('name_km', 150)->nullable();
            $table->string('currency', 10)->default('USD');
            $table->decimal('base_salary', 12, 2);
            $table->json('allowances')->nullable(); // [{name, amount}]
            $table->json('deductions')->nullable(); // [{name, amount}]
            $table->decimal('tax_rate_percent', 5, 2)->default(10.00);
            $table->decimal('nssf_rate_percent', 5, 2)->default(2.00);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('employee_salaries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained('employees')->cascadeOnDelete();
            $table->foreignId('salary_structure_id')->nullable()->constrained('salary_structures')->nullOnDelete();
            $table->decimal('base_salary', 12, 2);
            $table->decimal('monthly_allowances', 12, 2)->default(0);
            $table->decimal('monthly_deductions', 12, 2)->default(0);
            $table->string('currency', 10)->default('USD');
            $table->string('bank_name', 120)->nullable();
            $table->string('bank_account', 80)->nullable();
            $table->date('effective_date');
            $table->timestamps();
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->string('run_code', 40)->unique();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('status', 20)->default('draft'); // draft, processed, approved, paid
            $table->decimal('total_gross', 14, 2)->default(0);
            $table->decimal('total_deductions', 14, 2)->default(0);
            $table->decimal('total_net', 14, 2)->default(0);
            $table->unsignedInteger('employee_count')->default(0);
            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['year', 'month']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained('payroll_runs')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->decimal('base_salary', 12, 2);
            $table->decimal('allowances', 12, 2)->default(0);
            $table->decimal('overtime_pay', 12, 2)->default(0);
            $table->decimal('bonuses', 12, 2)->default(0);
            $table->decimal('gross_pay', 12, 2);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('statutory_nssf', 12, 2)->default(0);
            $table->decimal('other_deductions', 12, 2)->default(0);
            $table->decimal('net_pay', 12, 2);
            $table->string('currency', 10)->default('USD');
            $table->json('breakdown')->nullable();
            $table->string('status', 20)->default('issued'); // issued, paid
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('employee_salaries');
        Schema::dropIfExists('salary_structures');
        Schema::dropIfExists('employee_change_requests');
    }
};
