<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('contract_number', 50)->unique();
            $table->string('contract_type', 30)->default('fdc'); // fdc, udc, probation, internship, consultant
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->date('probation_end_date')->nullable();
            $table->decimal('base_salary', 12, 2)->default(0);
            $table->string('currency', 10)->default('USD');
            $table->string('status', 30)->default('active'); // active, renewed, expired, terminated
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('loan_number', 50)->unique();
            $table->string('loan_type', 30)->default('salary_advance'); // salary_advance, personal_loan, emergency_loan
            $table->decimal('principal_amount', 12, 2);
            $table->decimal('installment_amount', 12, 2);
            $table->decimal('remaining_balance', 12, 2);
            $table->string('currency', 10)->default('USD');
            $table->string('start_month', 7); // YYYY-MM
            $table->text('reason')->nullable();
            $table->string('status', 30)->default('pending'); // pending, approved, rejected, repaid
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::table('app_notifications', function (Blueprint $table) {
            if (! Schema::hasColumn('app_notifications', 'action_url')) {
                $table->string('action_url', 255)->nullable()->after('body_km');
            }
        });
    }

    public function down(): void
    {
        Schema::table('app_notifications', function (Blueprint $table) {
            if (Schema::hasColumn('app_notifications', 'action_url')) {
                $table->dropColumn('action_url');
            }
        });
        Schema::dropIfExists('employee_loans');
        Schema::dropIfExists('employee_contracts');
    }
};
