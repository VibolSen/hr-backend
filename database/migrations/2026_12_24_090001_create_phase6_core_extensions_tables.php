<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_dependents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('full_name', 150);
            $table->string('relationship', 60); // spouse, child, parent, other
            $table->date('date_of_birth')->nullable();
            $table->string('national_id', 80)->nullable();
            $table->string('phone', 40)->nullable();
            $table->boolean('is_tax_dependent')->default(false);
            $table->boolean('is_insurance_beneficiary')->default(false);
            $table->timestamps();
        });

        Schema::create('preboarding_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')->constrained('candidates')->cascadeOnDelete();
            $table->foreignId('application_id')->nullable()->constrained('applications')->nullOnDelete();
            $table->date('expected_start_date');
            $table->string('background_check_status', 30)->default('pending'); // pending, in_progress, cleared, flagged
            $table->string('welcome_kit_status', 30)->default('pending'); // pending, ordered, shipped, delivered
            $table->boolean('documents_completed')->default(false);
            $table->string('status', 30)->default('active'); // active, ready_for_day1, converted, withdrawn
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('preboarding_milestones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('preboarding_case_id')->constrained('preboarding_cases')->cascadeOnDelete();
            $table->string('title_en', 180);
            $table->string('title_km', 180)->nullable();
            $table->integer('due_days_before_start')->default(7);
            $table->boolean('is_completed')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('preboarding_milestones');
        Schema::dropIfExists('preboarding_cases');
        Schema::dropIfExists('employee_dependents');
    }
};
