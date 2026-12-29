<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hr_system_settings', function (Blueprint $table) {
            $table->id();
            $table->json('working_days')->nullable(); // ["mon","tue","wed","thu","fri"]
            $table->unsignedSmallInteger('late_grace_minutes')->default(15);
            $table->decimal('overtime_weekday_multiplier', 4, 2)->default(1.50);
            $table->decimal('overtime_holiday_multiplier', 4, 2)->default(2.00);
            $table->boolean('strict_geofence')->default(false);
            $table->unsignedTinyInteger('payroll_pay_day')->default(25);
            $table->decimal('usd_to_khr_rate', 10, 2)->default(4100.00);
            $table->decimal('default_tax_rate_percent', 5, 2)->default(10.00);
            $table->decimal('default_nssf_rate_percent', 5, 2)->default(2.00);
            $table->string('bank_transfer_format', 30)->default('aba'); // aba, acleda, wing, generic
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hr_system_settings');
    }
};
