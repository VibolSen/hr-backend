<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('framework', 20)->default('OKR'); // OKR, MBO
            $table->string('title_en', 200);
            $table->string('title_km', 200)->nullable();
            $table->text('key_results')->nullable();
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('on_track'); // on_track, at_risk, completed
            $table->timestamps();
        });

        Schema::create('continuous_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('to_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('type', 30)->default('praise'); // praise, constructive, coaching
            $table->text('message');
            $table->boolean('is_public')->default(true);
            $table->timestamps();
        });

        Schema::create('review_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 150);
            $table->string('name_km', 150)->nullable();
            $table->string('frequency', 30)->default('annual'); // quarterly, half_yearly, annual
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('active'); // draft, active, calibration, closed
            $table->timestamps();
        });

        Schema::create('performance_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_cycle_id')->constrained('review_cycles')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('review_type', 20)->default('manager'); // self, manager, peer_360
            $table->decimal('performance_score', 3, 2)->default(3.00); // 1-5
            $table->decimal('potential_score', 3, 2)->default(3.00); // 1-5 (for 9-box)
            $table->string('nine_box_label', 50)->nullable();
            $table->text('summary')->nullable();
            $table->string('status', 20)->default('submitted'); // draft, submitted, calibrated
            $table->timestamps();
        });

        Schema::create('performance_improvement_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('title', 180);
            $table->text('objectives');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('active'); // active, completed, failed
            $table->timestamps();
        });

        Schema::create('succession_plans', function (Blueprint $table) {
            $table->id();
            $table->string('critical_role', 150);
            $table->foreignId('incumbent_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('successor_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('readiness', 30)->default('ready_1_year'); // ready_now, ready_1_year, ready_2_years
            $table->text('development_notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('succession_plans');
        Schema::dropIfExists('performance_improvement_plans');
        Schema::dropIfExists('performance_reviews');
        Schema::dropIfExists('review_cycles');
        Schema::dropIfExists('continuous_feedback');
        Schema::dropIfExists('goals');
    }
};
