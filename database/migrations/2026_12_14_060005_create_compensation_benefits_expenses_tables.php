<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_review_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 150);
            $table->string('name_km', 150)->nullable();
            $table->unsignedSmallInteger('year');
            $table->decimal('budget_percent', 5, 2)->default(5.00);
            $table->string('status', 20)->default('open'); // open, closed
            $table->timestamps();
        });

        Schema::create('merit_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('salary_review_cycle_id')->constrained('salary_review_cycles')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->decimal('current_salary', 12, 2);
            $table->decimal('proposed_salary', 12, 2);
            $table->decimal('increase_percent', 5, 2);
            $table->text('justification')->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('benefit_plans', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name_en', 150);
            $table->string('name_km', 150)->nullable();
            $table->string('category', 40); // health_insurance, retirement, allowance, wellness
            $table->string('provider', 120)->nullable();
            $table->decimal('employer_contribution', 10, 2)->default(0);
            $table->decimal('employee_contribution', 10, 2)->default(0);
            $table->string('currency', 10)->default('USD');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('benefit_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('benefit_plan_id')->constrained('benefit_plans')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('enrolled_at');
            $table->string('status', 20)->default('active'); // active, cancelled
            $table->timestamps();
            $table->unique(['benefit_plan_id', 'employee_id']);
        });

        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->string('claim_number', 30)->unique();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('category', 40); // travel, meals, equipment, training, software, other
            $table->date('expense_date');
            $table->decimal('amount', 12, 2);
            $table->string('currency', 10)->default('USD');
            $table->string('merchant', 150)->nullable();
            $table->text('description')->nullable();
            $table->string('receipt_path', 500)->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected, reimbursed
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('reimbursed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_claims');
        Schema::dropIfExists('benefit_enrollments');
        Schema::dropIfExists('benefit_plans');
        Schema::dropIfExists('merit_proposals');
        Schema::dropIfExists('salary_review_cycles');
    }
};
