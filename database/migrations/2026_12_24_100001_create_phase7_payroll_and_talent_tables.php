<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_country_profiles', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name_en', 120);
            $table->string('name_km', 120)->nullable();
            $table->string('currency', 10)->default('USD');
            $table->json('tax_slabs_json')->nullable();
            $table->json('statutory_rules_json')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('payroll_groups', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique();
            $table->string('name', 120);
            $table->foreignId('country_profile_id')->nullable()->constrained('payroll_country_profiles')->nullOnDelete();
            $table->string('pay_frequency', 30)->default('monthly'); // monthly, biweekly, weekly
            $table->unsignedTinyInteger('pay_day')->default(25);
            $table->timestamps();
        });

        Schema::create('talent_pool_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('candidate_id')->constrained('candidates')->cascadeOnDelete();
            $table->json('skills_tags')->nullable();
            $table->string('availability_status', 30)->default('available'); // available, passive, contacted, hired
            $table->text('notes')->nullable();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('recruitment_referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->nullable()->constrained('job_postings')->nullOnDelete();
            $table->foreignId('candidate_id')->constrained('candidates')->cascadeOnDelete();
            $table->foreignId('referrer_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('agency_name', 150)->nullable();
            $table->string('referral_type', 30)->default('employee'); // employee, agency
            $table->string('status', 30)->default('submitted'); // submitted, interviewing, hired, bonus_paid, rejected
            $table->decimal('bonus_amount', 12, 2)->default(0);
            $table->timestamp('bonus_paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_referrals');
        Schema::dropIfExists('talent_pool_entries');
        Schema::dropIfExists('payroll_groups');
        Schema::dropIfExists('payroll_country_profiles');
    }
};
