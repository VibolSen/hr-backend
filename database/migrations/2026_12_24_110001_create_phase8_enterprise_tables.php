<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_settings', function (Blueprint $table) {
            $table->id();
            $table->string('name_en', 180)->default('HRM System');
            $table->string('name_km', 180)->nullable();
            $table->string('logo_path', 255)->nullable();
            $table->string('tax_id', 80)->nullable();
            $table->string('nssf_number', 80)->nullable();
            $table->string('address', 300)->nullable();
            $table->json('working_days_json')->nullable();
            $table->string('work_start_time', 10)->default('08:30');
            $table->string('work_end_time', 10)->default('17:30');
            $table->unsignedTinyInteger('fiscal_year_start_month')->default(1);
            $table->timestamps();
        });

        Schema::create('notification_channels', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 40)->unique(); // email, telegram, slack
            $table->boolean('enabled')->default(false);
            $table->json('config_json')->nullable();
            $table->timestamps();
        });

        Schema::create('user_notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->boolean('email_enabled')->default(true);
            $table->boolean('telegram_enabled')->default(false);
            $table->boolean('slack_enabled')->default(false);
            $table->boolean('in_app_enabled')->default(true);
            $table->timestamps();
        });

        Schema::create('company_assets', function (Blueprint $table) {
            $table->id();
            $table->string('asset_tag', 60)->unique();
            $table->string('name', 180);
            $table->string('category', 60)->default('laptop'); // laptop, monitor, phone, badge, accessory
            $table->string('serial_number', 120)->nullable();
            $table->string('status', 30)->default('available'); // available, assigned, maintenance, retired
            $table->foreignId('assigned_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->timestamp('returned_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_assets');
        Schema::dropIfExists('user_notification_preferences');
        Schema::dropIfExists('notification_channels');
        Schema::dropIfExists('company_settings');
    }
};
