<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profile_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->json('requested_changes');
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('pending'); // pending, approved, rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('review_notes')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->string('title_en', 200);
            $table->string('title_km', 200)->nullable();
            $table->text('body_en');
            $table->text('body_km')->nullable();
            $table->string('category', 40)->default('general'); // general, policy, event, urgent
            $table->boolean('is_pinned')->default(false);
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hr_policies', function (Blueprint $table) {
            $table->id();
            $table->string('title_en', 200);
            $table->string('title_km', 200)->nullable();
            $table->string('category', 60)->default('general');
            $table->string('version', 20)->default('1.0');
            $table->longText('content_en');
            $table->longText('content_km')->nullable();
            $table->string('file_path', 500)->nullable();
            $table->boolean('requires_acknowledgment')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('policy_acknowledgments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hr_policy_id')->constrained('hr_policies')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->timestamp('acknowledged_at')->useCurrent();
            $table->unique(['hr_policy_id', 'employee_id']);
        });

        Schema::create('knowledge_base_articles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 160)->unique();
            $table->string('category', 60)->default('general');
            $table->string('title_en', 200);
            $table->string('title_km', 200)->nullable();
            $table->longText('content_en');
            $table->longText('content_km')->nullable();
            $table->boolean('is_published')->default(true);
            $table->unsignedInteger('views_count')->default(0);
            $table->timestamps();
        });

        Schema::create('helpdesk_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_number', 30)->unique();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('category', 60)->default('general'); // payroll, leave, benefits, it, policy, general
            $table->string('priority', 20)->default('medium'); // low, medium, high, urgent
            $table->string('subject', 200);
            $table->text('description');
            $table->string('status', 20)->default('open'); // open, in_progress, resolved, closed
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('helpdesk_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('helpdesk_ticket_id')->constrained('helpdesk_tickets')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->boolean('is_internal')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('helpdesk_comments');
        Schema::dropIfExists('helpdesk_tickets');
        Schema::dropIfExists('knowledge_base_articles');
        Schema::dropIfExists('policy_acknowledgments');
        Schema::dropIfExists('hr_policies');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('profile_change_requests');
    }
};
