<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_requisitions', function (Blueprint $table) {
            $table->id();
            $table->string('req_code', 30)->unique();
            $table->string('title', 180);
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->unsignedInteger('headcount')->default(1);
            $table->string('employment_type', 40)->default('full_time');
            $table->decimal('budget_salary_min', 12, 2)->nullable();
            $table->decimal('budget_salary_max', 12, 2)->nullable();
            $table->text('justification')->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected, closed
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('job_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_requisition_id')->nullable()->constrained('job_requisitions')->nullOnDelete();
            $table->string('slug', 180)->unique();
            $table->string('title_en', 180);
            $table->string('title_km', 180)->nullable();
            $table->longText('description_en');
            $table->longText('description_km')->nullable();
            $table->string('location_name', 120)->nullable();
            $table->string('employment_type', 40)->default('full_time');
            $table->string('status', 20)->default('open'); // draft, open, closed
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('candidates', function (Blueprint $table) {
            $table->id();
            $table->string('full_name', 150);
            $table->string('email', 191)->unique();
            $table->string('phone', 40)->nullable();
            $table->string('source', 60)->default('career_page'); // career_page, linkedin, referral, job_board
            $table->json('tags')->nullable();
            $table->string('resume_path', 500)->nullable();
            $table->longText('parsed_resume_text')->nullable();
            $table->decimal('acquisition_cost', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_posting_id')->constrained('job_postings')->cascadeOnDelete();
            $table->foreignId('candidate_id')->constrained('candidates')->cascadeOnDelete();
            $table->string('stage', 30)->default('screening'); // screening, interview, assessment, offer, hired, rejected
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('hired_at')->nullable();
            $table->timestamps();
            $table->unique(['job_posting_id', 'candidate_id']);
        });

        Schema::create('interviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
            $table->foreignId('interviewer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('scheduled_at');
            $table->string('mode', 30)->default('video'); // video, onsite, phone
            $table->string('meeting_link', 300)->nullable();
            $table->unsignedTinyInteger('score')->nullable(); // 1-5
            $table->text('feedback')->nullable();
            $table->string('recommendation', 30)->nullable(); // strong_hire, hire, hold, no_hire
            $table->string('status', 20)->default('scheduled'); // scheduled, completed, cancelled
            $table->timestamps();
        });

        Schema::create('offer_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
            $table->decimal('offered_salary', 12, 2);
            $table->string('currency', 10)->default('USD');
            $table->date('start_date');
            $table->text('terms')->nullable();
            $table->string('status', 20)->default('sent'); // draft, sent, accepted, declined
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_letters');
        Schema::dropIfExists('interviews');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('candidates');
        Schema::dropIfExists('job_postings');
        Schema::dropIfExists('job_requisitions');
    }
};
