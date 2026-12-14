<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_retention_policies', function (Blueprint $table) {
            $table->id();
            $table->string('entity_type', 60)->unique(); // employees, audit_logs, candidates, payroll
            $table->unsignedInteger('retention_days')->default(2555); // ~7 years
            $table->boolean('auto_anonymize')->default(false);
            $table->timestamp('last_executed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('data_consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('purpose', 80); // personal_data, payroll_processing, analytics, marketing
            $table->boolean('granted')->default(true);
            $table->timestamp('consented_at')->useCurrent();
            $table->timestamps();
            $table->unique(['user_id', 'purpose']);
        });

        Schema::create('compliance_reminders', function (Blueprint $table) {
            $table->id();
            $table->string('title_en', 180);
            $table->string('title_km', 180)->nullable();
            $table->string('jurisdiction', 60)->default('Cambodia Labor Law');
            $table->date('due_date');
            $table->string('status', 20)->default('upcoming'); // upcoming, completed, overdue
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 150);
            $table->string('name_km', 150)->nullable();
            $table->string('module', 50); // leave, expense, requisition, employee_change
            $table->json('steps'); // [{level, role_slug, escalate_after_hours}]
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('channel', 20)->default('in_app'); // in_app, email, sms
            $table->string('title_en', 180);
            $table->string('title_km', 180)->nullable();
            $table->text('body_en');
            $table->text('body_km')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::create('custom_reports', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('dataset', 50); // employees, leave_requests, payroll, attendance
            $table->json('fields');
            $table->json('filters')->nullable();
            $table->string('schedule_cron', 40)->nullable();
            $table->string('recipient_email', 191)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('integration_connectors', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 50)->unique(); // google_workspace, microsoft_365, quickbooks, xero, mcp_server
            $table->string('display_name', 120);
            $table->string('category', 40); // directory, accounting, ai_mcp
            $table->boolean('enabled')->default(false);
            $table->json('config')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('api_webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('target_url', 500);
            $table->json('events');
            $table->string('secret', 120);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_webhooks');
        Schema::dropIfExists('integration_connectors');
        Schema::dropIfExists('custom_reports');
        Schema::dropIfExists('app_notifications');
        Schema::dropIfExists('workflow_definitions');
        Schema::dropIfExists('compliance_reminders');
        Schema::dropIfExists('data_consents');
        Schema::dropIfExists('data_retention_policies');
    }
};
