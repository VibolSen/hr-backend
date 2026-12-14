<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('onboarding_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 150);
            $table->string('name_km', 150)->nullable();
            $table->string('department_code', 30)->nullable();
            $table->json('default_tasks');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('onboarding_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('template_id')->nullable()->constrained('onboarding_templates')->nullOnDelete();
            $table->date('start_date');
            $table->date('target_completion_date')->nullable();
            $table->string('status', 30)->default('in_progress'); // in_progress, completed
            $table->text('welcome_message_en')->nullable();
            $table->text('welcome_message_km')->nullable();
            $table->timestamps();
        });

        Schema::create('onboarding_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('onboarding_case_id')->constrained('onboarding_cases')->cascadeOnDelete();
            $table->string('title_en', 200);
            $table->string('title_km', 200)->nullable();
            $table->string('assigned_role', 30); // hr, it, manager, new_hire
            $table->string('category', 40)->default('checklist'); // checklist, document, training, provisioning
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('pending'); // pending, completed
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('provisioning_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('onboarding_case_id')->constrained('onboarding_cases')->cascadeOnDelete();
            $table->string('item_type', 40); // laptop, email, badge, software, vpn
            $table->string('item_name', 150);
            $table->string('status', 20)->default('requested'); // requested, approved, provisioned
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('offboarding_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('last_working_day');
            $table->string('reason', 80)->default('resignation'); // resignation, retirement, termination, contract_end
            $table->string('status', 30)->default('in_progress'); // in_progress, completed
            $table->boolean('access_revoked')->default(false);
            $table->timestamp('access_revoked_at')->nullable();
            $table->text('exit_interview_notes')->nullable();
            $table->unsignedTinyInteger('exit_satisfaction_score')->nullable();
            $table->decimal('final_settlement_amount', 12, 2)->default(0);
            $table->string('settlement_status', 20)->default('pending'); // pending, calculated, paid
            $table->timestamps();
        });

        Schema::create('asset_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('offboarding_case_id')->constrained('offboarding_cases')->cascadeOnDelete();
            $table->string('asset_name', 150);
            $table->string('asset_tag', 60)->nullable();
            $table->string('condition', 40)->default('pending'); // pending, good, damaged, missing
            $table->boolean('returned')->default(false);
            $table->timestamp('returned_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_returns');
        Schema::dropIfExists('offboarding_cases');
        Schema::dropIfExists('provisioning_requests');
        Schema::dropIfExists('onboarding_tasks');
        Schema::dropIfExists('onboarding_cases');
        Schema::dropIfExists('onboarding_templates');
    }
};
