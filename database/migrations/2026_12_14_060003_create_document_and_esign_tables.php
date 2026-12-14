<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_templates', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('title_en', 180);
            $table->string('title_km', 180)->nullable();
            $table->string('category', 50)->default('contract'); // contract, letter, certificate, policy
            $table->longText('body_en');
            $table->longText('body_km')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('hr_documents', function (Blueprint $table) {
            $table->id();
            $table->string('title_en', 200);
            $table->string('title_km', 200)->nullable();
            $table->string('category', 50)->default('policy'); // contract, letter, policy, compliance, certificate
            $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('access_level', 30)->default('company'); // company, hr_only, manager, employee_private
            $table->unsignedInteger('current_version')->default(1);
            $table->string('file_path', 500)->nullable();
            $table->date('expiry_date')->nullable();
            $table->boolean('requires_signature')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hr_document_id')->constrained('hr_documents')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('file_path', 500);
            $table->string('change_summary', 255)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('signature_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hr_document_id')->constrained('hr_documents')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('status', 20)->default('pending'); // pending, signed, declined
            $table->string('signer_name', 150)->nullable();
            $table->text('signature_data')->nullable(); // typed or SVG/base64 signature
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signature_requests');
        Schema::dropIfExists('document_versions');
        Schema::dropIfExists('hr_documents');
        Schema::dropIfExists('document_templates');
    }
};
