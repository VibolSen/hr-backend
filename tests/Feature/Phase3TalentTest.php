<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Course;
use App\Models\Employee;
use App\Models\ReviewCycle;
use App\Models\Survey;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase3TalentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_recruitment_ats_pipeline_interviews_and_offers(): void
    {
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();

        // Public careers endpoint works without auth
        $this->getJson('/api/v1/careers')->assertOk()->assertJsonCount(1, 'data');

        // Requisition -> auto-creates job posting on approval
        $req = $this->actingAs($admin)->postJson('/api/v1/recruitment/requisitions', [
            'title' => 'Product Manager',
            'headcount' => 1,
        ])->assertStatus(201);

        $this->actingAs($admin)
            ->postJson('/api/v1/recruitment/requisitions/'.$req->json('data.id').'/approve', ['status' => 'approved'])
            ->assertOk();

        // Move application stage + schedule interview + create offer
        $app = Application::firstOrFail();
        $this->actingAs($admin)->postJson("/api/v1/recruitment/applications/{$app->id}/interviews", [
            'scheduled_at' => '2026-12-20 10:00:00',
            'mode' => 'video',
            'score' => 5,
            'recommendation' => 'strong_hire',
        ])->assertStatus(201);

        $this->actingAs($admin)->postJson("/api/v1/recruitment/applications/{$app->id}/offers", [
            'offered_salary' => 2400,
            'start_date' => '2027-01-05',
        ])->assertStatus(201);

        $this->actingAs($admin)->getJson('/api/v1/recruitment/overview')
            ->assertOk()
            ->assertJsonStructure(['requisitions', 'postings', 'candidates', 'applications', 'analytics']);
    }

    public function test_performance_learning_and_anonymous_engagement_surveys(): void
    {
        $admin = User::where('email', 'admin@hrm.local')->firstOrFail();
        $empUser = User::where('email', 'employee@hrm.local')->firstOrFail();
        $staff = Employee::where('employee_code', 'EMP-004')->firstOrFail();
        $cycle = ReviewCycle::firstOrFail();

        // Submit 9-Box performance review
        $this->actingAs($admin)->postJson('/api/v1/performance/reviews', [
            'review_cycle_id' => $cycle->id,
            'employee_id' => $staff->id,
            'review_type' => 'manager',
            'performance_score' => 4.5,
            'potential_score' => 4.5,
            'summary' => 'Outstanding delivery across all modules.',
        ])->assertStatus(201)->assertJsonPath('data.nine_box_label', 'Star / Top Talent');

        // Course enrollment & progress
        $course = Course::firstOrFail();
        $enroll = $this->actingAs($empUser)->postJson("/api/v1/learning/courses/{$course->id}/enroll")->assertStatus(201);
        $this->actingAs($empUser)
            ->patchJson('/api/v1/learning/enrollments/'.$enroll->json('data.id'), ['progress_percent' => 100])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        // Anonymous survey response + sentiment
        $survey = Survey::firstOrFail();
        $this->actingAs($empUser)->postJson("/api/v1/engagement/surveys/{$survey->id}/respond", [
            'overall_score' => 5,
            'comment' => 'Great team culture and strong support!',
        ])->assertStatus(201)->assertJsonPath('data.sentiment', 'positive');

        // Recognition
        $this->actingAs($admin)->postJson('/api/v1/engagement/recognitions', [
            'to_employee_id' => $staff->id,
            'badge' => 'innovator',
            'points' => 100,
            'message' => 'Awesome work on bilingual localization!',
        ])->assertStatus(201);
    }
}
