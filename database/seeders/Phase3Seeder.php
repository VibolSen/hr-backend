<?php

namespace Database\Seeders;

use App\Models\Application;
use App\Models\Candidate;
use App\Models\Certification;
use App\Models\Course;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeSkill;
use App\Models\Goal;
use App\Models\JobPosting;
use App\Models\LearningBudget;
use App\Models\ReviewCycle;
use App\Models\Skill;
use App\Models\Survey;
use Illuminate\Database\Seeder;

class Phase3Seeder extends Seeder
{
    public function run(): void
    {
        $eng = Department::where('code', 'ENG')->first();
        $staff = Employee::where('employee_code', 'EMP-004')->first();
        $mgr = Employee::where('employee_code', 'EMP-003')->first();

        // Job Posting + Sample Candidate & Application
        $posting = JobPosting::firstOrCreate(['slug' => 'senior-fullstack-engineer'], [
            'title_en' => 'Senior Full-Stack Engineer (Laravel & Next.js)',
            'title_km' => 'វិស្វករសូហ្វវែរជាន់ខ្ពស់ (Laravel & Next.js)',
            'description_en' => 'Build scalable enterprise HR modules with Laravel 13, MySQL, MinIO, and Next.js 16.',
            'description_km' => 'អភិវឌ្ឍប្រព័ន្ធគ្រប់គ្រងធនធានមនុស្សជាមួយ Laravel 13, MySQL, MinIO និង Next.js 16។',
            'location_name' => 'Phnom Penh HQ',
            'employment_type' => 'full_time',
            'status' => 'open',
            'published_at' => now(),
        ]);

        $cand = Candidate::firstOrCreate(['email' => 'vannak.dev@example.com'], [
            'full_name' => 'Vannak Chann',
            'phone' => '+855 17 555 888',
            'source' => 'linkedin',
            'tags' => ['Laravel', 'Next.js', 'MySQL'],
            'acquisition_cost' => 120,
        ]);

        Application::firstOrCreate(['job_posting_id' => $posting->id, 'candidate_id' => $cand->id], [
            'stage' => 'interview',
            'rating' => 5,
            'notes' => 'Strong backend and TypeScript portfolio.',
        ]);

        // Performance Cycle & Goal
        ReviewCycle::firstOrCreate(['name_en' => '2026 Annual Performance Review'], [
            'name_km' => 'ការវាយតម្លៃលទ្ធផលការងារប្រចាំឆ្នាំ ២០២៦',
            'frequency' => 'annual',
            'start_date' => '2026-11-01',
            'end_date' => '2026-12-31',
            'status' => 'active',
        ]);

        if ($staff) {
            Goal::firstOrCreate(['employee_id' => $staff->id, 'title_en' => 'Deliver HRM Core Platform v1.0'], [
                'framework' => 'OKR',
                'title_km' => 'ដាក់ឱ្យដំណើរការប្រព័ន្ធ HRM ជំនាន់ ១.០',
                'key_results' => '100% bilingual EN/KM coverage; <2s page load time',
                'progress_percent' => 75,
                'due_date' => '2026-12-31',
                'status' => 'on_track',
            ]);

            Certification::firstOrCreate(['employee_id' => $staff->id, 'name' => 'AWS Solutions Architect Associate'], [
                'issuing_org' => 'Amazon Web Services',
                'issued_date' => '2024-06-01',
                'expiry_date' => '2027-06-01',
            ]);
        }

        // Learning Catalog, Skills & Budget
        Course::firstOrCreate(['code' => 'CRS-LEAD'], [
            'title_en' => 'People Leadership & Coaching Essentials',
            'title_km' => 'មូលដ្ឋានគ្រឹះនៃភាពជាអ្នកដឹកនាំ និងការបង្វឹកក្រុម',
            'provider' => 'Internal Academy',
            'delivery_type' => 'internal',
            'duration_hours' => 8,
            'cost' => 0,
        ]);
        Course::firstOrCreate(['code' => 'CRS-SEC'], [
            'title_en' => 'Enterprise Data Privacy & GDPR Compliance',
            'title_km' => 'សុវត្ថិភាពទិន្នន័យ និងការអនុលោមតាម GDPR',
            'provider' => 'Coursera Enterprise',
            'delivery_type' => 'online',
            'duration_hours' => 6,
            'cost' => 49,
        ]);

        $skillCloud = Skill::firstOrCreate(['name' => 'Cloud Architecture'], ['category' => 'technical']);
        if ($staff) {
            EmployeeSkill::firstOrCreate(['employee_id' => $staff->id, 'skill_id' => $skillCloud->id], [
                'current_level' => 3,
                'target_level' => 5,
            ]);
        }

        if ($eng) {
            LearningBudget::firstOrCreate(['department_id' => $eng->id, 'year' => 2026], [
                'allocated_amount' => 12000,
                'spent_amount' => 3400,
            ]);
        }

        // Pulse Survey
        Survey::firstOrCreate(['title_en' => 'Q4 2026 Employee Pulse Survey'], [
            'title_km' => 'ការស្ទង់មតិបុគ្គលិកប្រចាំត្រីមាសទី ៤ ឆ្នាំ ២០២៦',
            'type' => 'pulse',
            'is_anonymous' => true,
            'questions' => [
                'How satisfied are you with your work-life balance?',
                'Do you feel supported by your manager and team?',
            ],
            'status' => 'open',
        ]);
    }
}
