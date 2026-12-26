<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_policies', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('min_password_length')->default(8);
            $table->boolean('require_uppercase')->default(false);
            $table->boolean('require_numbers')->default(false);
            $table->boolean('require_symbols')->default(false);
            $table->unsignedSmallInteger('password_expiry_days')->default(0); // 0 = never
            $table->string('mfa_enforcement', 30)->default('optional'); // optional, admins_only, all_users
            $table->unsignedSmallInteger('max_login_attempts')->default(5);
            $table->unsignedSmallInteger('lockout_minutes')->default(15);
            $table->unsignedInteger('session_lifetime_minutes')->default(1440);
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedSmallInteger('failed_login_attempts')->default(0)->after('must_change_password');
            $table->timestamp('locked_until')->nullable()->after('failed_login_attempts');
            $table->timestamp('password_changed_at')->nullable()->after('locked_until');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['failed_login_attempts', 'locked_until', 'password_changed_at']);
        });
        Schema::dropIfExists('security_policies');
    }
};
