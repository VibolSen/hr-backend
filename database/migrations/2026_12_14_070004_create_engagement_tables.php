<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surveys', function (Blueprint $table) {
            $table->id();
            $table->string('title_en', 180);
            $table->string('title_km', 180)->nullable();
            $table->string('type', 30)->default('pulse'); // pulse, engagement
            $table->boolean('is_anonymous')->default(true);
            $table->json('questions');
            $table->string('status', 20)->default('open'); // draft, open, closed
            $table->timestamps();
        });

        Schema::create('survey_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survey_id')->constrained('surveys')->cascadeOnDelete();
            $table->string('respondent_hash', 64)->nullable(); // anonymous token hash
            $table->unsignedTinyInteger('overall_score'); // 1-5
            $table->json('answers')->nullable();
            $table->text('comment')->nullable();
            $table->string('sentiment', 20)->default('neutral'); // positive, neutral, negative
            $table->timestamps();
        });

        Schema::create('recognitions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('to_employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('badge', 60)->default('team_player'); // team_player, innovator, customer_hero, mentor
            $table->unsignedInteger('points')->default(50);
            $table->text('message');
            $table->timestamps();
        });

        Schema::create('survey_action_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('survey_id')->constrained('surveys')->cascadeOnDelete();
            $table->string('title', 180);
            $table->string('owner_name', 120)->nullable();
            $table->date('due_date')->nullable();
            $table->string('status', 20)->default('open'); // open, in_progress, completed
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_action_plans');
        Schema::dropIfExists('recognitions');
        Schema::dropIfExists('survey_responses');
        Schema::dropIfExists('surveys');
    }
};
