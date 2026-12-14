<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('locale', 10)->default('en')->after('password');
            $table->string('timezone', 64)->default('Asia/Phnom_Penh')->after('locale');
            $table->string('currency', 10)->default('USD')->after('timezone');
            $table->string('status', 20)->default('active')->after('currency');
            $table->boolean('mfa_enabled')->default(false)->after('status');
            $table->text('mfa_secret')->nullable()->after('mfa_enabled');
            $table->json('mfa_recovery_codes')->nullable()->after('mfa_secret');
            $table->string('sso_provider', 50)->nullable()->after('mfa_recovery_codes');
            $table->string('sso_subject', 191)->nullable()->after('sso_provider');
            $table->string('avatar_path', 255)->nullable()->after('sso_subject');
            $table->timestamp('last_login_at')->nullable()->after('avatar_path');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'locale',
                'timezone',
                'currency',
                'status',
                'mfa_enabled',
                'mfa_secret',
                'mfa_recovery_codes',
                'sso_provider',
                'sso_subject',
                'avatar_path',
                'last_login_at',
            ]);
        });
    }
};
