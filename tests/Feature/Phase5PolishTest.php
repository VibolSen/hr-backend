<?php

namespace Tests\Feature;

use App\Models\JobPosting;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Phase5PolishTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_careers_apply_with_minio_cv_upload(): void
    {
        Storage::fake('minio');
        config(['filesystems.default' => 'minio']);

        $posting = JobPosting::create([
            'slug' => 'senior-laravel-dev',
            'title_en' => 'Senior Laravel Developer',
            'title_km' => 'អ្នកអភិវឌ្ឍន៍ Laravel ជាន់ខ្ពស់',
            'description_en' => 'Build HRM systems.',
            'employment_type' => 'full_time',
            'status' => 'open',
            'published_at' => now(),
        ]);

        $cv = UploadedFile::fake()->create('candidate_cv.pdf', 50, 'application/pdf');

        $res = $this->post('/api/v1/careers/apply', [
            'job_posting_id' => $posting->id,
            'full_name' => 'Vanna Sok',
            'email' => 'vanna@example.com',
            'phone' => '+855 12 888 999',
            'notes' => '5 years PHP/Laravel experience',
            'resume' => $cv,
        ], ['Accept' => 'application/json']);

        $res->assertStatus(201)
            ->assertJsonPath('data.stage', 'screening')
            ->assertJsonPath('data.candidate.email', 'vanna@example.com')
            ->assertJsonPath('data.candidate.has_resume', true)
            ->assertJsonMissingPath('data.candidate.resume_path');

        $candidate = \App\Models\Candidate::where('email', 'vanna@example.com')->firstOrFail();
        $this->assertNotNull($candidate->resume_path);
        Storage::disk('minio')->assertExists($candidate->resume_path);
    }

    public function test_forgot_and_reset_password_flow(): void
    {
        $user = User::factory()->create([
            'email' => 'recover@hrm.local',
            'password' => Hash::make('OldSecret123!'),
        ]);

        $forgot = $this->postJson('/api/v1/auth/forgot-password', [
            'email' => 'recover@hrm.local',
        ]);

        $forgot->assertOk();
        $token = $forgot->json('reset_token');
        $this->assertNotEmpty($token);

        // Wrong token rejected
        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'recover@hrm.local',
            'token' => 'invalid-token',
            'password' => 'NewSecret123!',
            'password_confirmation' => 'NewSecret123!',
        ])->assertStatus(422);

        // Expired token (> 60 minutes) rejected (Carbon 3 regression test)
        \Illuminate\Support\Facades\DB::table('password_reset_tokens')
            ->where('email', 'recover@hrm.local')
            ->update(['created_at' => now()->subMinutes(90)]);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'recover@hrm.local',
            'token' => $token,
            'password' => 'NewSecret123!',
            'password_confirmation' => 'NewSecret123!',
        ])->assertStatus(422);

        // Fresh token succeeds
        $freshForgot = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'recover@hrm.local'])->assertOk();
        $freshToken = $freshForgot->json('reset_token');

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'recover@hrm.local',
            'token' => $freshToken,
            'password' => 'NewSecret123!',
            'password_confirmation' => 'NewSecret123!',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewSecret123!', $user->fresh()->password));
    }

    public function test_admin_course_and_requisition_crud_and_paginated_logs(): void
    {
        $admin = User::factory()->create();
        $role = Role::create(['name' => 'HR Admin', 'slug' => 'hr_admin']);
        $perm = Permission::create(['module' => 'employees', 'action' => 'manage', 'slug' => 'employees.manage', 'description' => 'Manage']);
        $role->permissions()->attach($perm->id);
        $admin->roles()->attach($role->id);

        Sanctum::actingAs($admin);

        // Course CRUD
        $course = $this->postJson('/api/v1/learning/courses', [
            'code' => 'CRS-500',
            'title_en' => 'Leadership 101',
            'title_km' => 'ភាពជាអ្នកដឹកនាំ ១០១',
            'duration_hours' => 6,
        ])->assertStatus(201);
        $courseId = $course->json('data.id');

        $this->putJson("/api/v1/learning/courses/{$courseId}", ['title_en' => 'Leadership 201'])
            ->assertOk()
            ->assertJsonPath('data.title_en', 'Leadership 201');

        $this->deleteJson("/api/v1/learning/courses/{$courseId}")->assertOk();

        // Requisition CRUD
        $req = $this->postJson('/api/v1/recruitment/requisitions', ['title' => 'QA Engineer', 'headcount' => 2])
            ->assertStatus(201);
        $reqId = $req->json('data.id');

        $this->putJson("/api/v1/recruitment/requisitions/{$reqId}", ['title' => 'Senior QA Engineer', 'headcount' => 3])
            ->assertOk()
            ->assertJsonPath('data.title', 'Senior QA Engineer');

        $this->deleteJson("/api/v1/recruitment/requisitions/{$reqId}")->assertOk();

        // Attendance & Payslips pagination shape
        $this->getJson('/api/v1/attendance/logs?per_page=10')
            ->assertOk()
            ->assertJsonStructure(['data', 'current_page', 'last_page', 'total', 'per_page']);
    }
}
