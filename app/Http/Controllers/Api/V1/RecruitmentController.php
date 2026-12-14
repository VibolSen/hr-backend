<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Candidate;
use App\Models\Interview;
use App\Models\JobPosting;
use App\Models\JobRequisition;
use App\Models\OfferLetter;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RecruitmentController extends Controller
{
    public function publicCareers(): JsonResponse
    {
        return response()->json([
            'data' => JobPosting::where('status', 'open')->orderByDesc('published_at')->get(),
        ]);
    }

    public function overview(): JsonResponse
    {
        $applications = Application::with(['candidate', 'jobPosting:id,title_en,title_km,slug', 'interviews', 'offerLetters'])->orderByDesc('created_at')->get();
        $hired = $applications->where('stage', 'hired');
        $avgDaysToHire = $hired->count() > 0
            ? round($hired->avg(fn ($a) => $a->created_at->diffInDays($a->hired_at ?? now())), 1)
            : 0;

        $bySource = Candidate::selectRaw('source, count(*) as count')->groupBy('source')->pluck('count', 'source');
        $avgCost = round((float) Candidate::avg('acquisition_cost'), 2);

        return response()->json([
            'requisitions' => JobRequisition::with(['department:id,name', 'location:id,name'])->orderByDesc('created_at')->get(),
            'postings' => JobPosting::withCount('applications')->orderByDesc('created_at')->get(),
            'candidates' => Candidate::orderByDesc('created_at')->get(),
            'applications' => $applications,
            'analytics' => [
                'open_postings' => JobPosting::where('status', 'open')->count(),
                'total_candidates' => Candidate::count(),
                'total_hired' => $hired->count(),
                'avg_time_to_hire_days' => $avgDaysToHire,
                'avg_cost_per_hire' => $avgCost,
                'by_source' => $bySource,
            ],
        ]);
    }

    public function storeRequisition(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'headcount' => ['nullable', 'integer', 'min:1'],
            'employment_type' => ['nullable', 'in:full_time,part_time,contract,intern'],
            'budget_salary_min' => ['nullable', 'numeric', 'min:0'],
            'budget_salary_max' => ['nullable', 'numeric', 'min:0'],
            'justification' => ['nullable', 'string'],
        ]);

        $req = JobRequisition::create([
            ...$validated,
            'req_code' => 'REQ-'.strtoupper(Str::random(5)),
            'requested_by' => $request->user()->id,
        ]);

        AuditLogService::record('created', $req, null, $req->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $req], 201);
    }

    public function approveRequisition(Request $request, JobRequisition $jobRequisition): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:approved,rejected']]);
        $jobRequisition->update([
            'status' => $validated['status'],
            'approved_by' => $request->user()->id,
        ]);

        if ($validated['status'] === 'approved') {
            JobPosting::firstOrCreate(
                ['job_requisition_id' => $jobRequisition->id],
                [
                    'slug' => Str::slug($jobRequisition->title.'-'.$jobRequisition->id),
                    'title_en' => $jobRequisition->title,
                    'description_en' => $jobRequisition->justification ?? 'We are hiring for '.$jobRequisition->title,
                    'employment_type' => $jobRequisition->employment_type,
                    'status' => 'open',
                    'published_at' => now(),
                ]
            );
        }

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $jobRequisition->fresh()]);
    }

    public function storeCandidate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:40'],
            'source' => ['nullable', 'string', 'max:60'],
            'tags' => ['nullable', 'array'],
            'job_posting_id' => ['nullable', 'integer', 'exists:job_postings,id'],
            'acquisition_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $candidate = Candidate::updateOrCreate(
            ['email' => $validated['email']],
            [
                'full_name' => $validated['full_name'],
                'phone' => $validated['phone'] ?? null,
                'source' => $validated['source'] ?? 'career_page',
                'tags' => $validated['tags'] ?? [],
                'acquisition_cost' => $validated['acquisition_cost'] ?? 0,
            ]
        );

        if (! empty($validated['job_posting_id'])) {
            Application::firstOrCreate([
                'job_posting_id' => $validated['job_posting_id'],
                'candidate_id' => $candidate->id,
            ]);
        }

        return response()->json(['message' => __('messages.crud.created'), 'data' => $candidate], 201);
    }

    public function moveStage(Request $request, Application $application): JsonResponse
    {
        $validated = $request->validate([
            'stage' => ['required', 'in:screening,interview,assessment,offer,hired,rejected'],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'notes' => ['nullable', 'string'],
        ]);

        $application->update([
            ...$validated,
            'hired_at' => $validated['stage'] === 'hired' ? now() : $application->hired_at,
        ]);

        AuditLogService::record('updated', $application, null, $application->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $application->fresh()]);
    }

    public function scheduleInterview(Request $request, Application $application): JsonResponse
    {
        $validated = $request->validate([
            'scheduled_at' => ['required', 'date'],
            'mode' => ['nullable', 'in:video,onsite,phone'],
            'meeting_link' => ['nullable', 'string', 'max:300'],
            'score' => ['nullable', 'integer', 'min:1', 'max:5'],
            'feedback' => ['nullable', 'string'],
            'recommendation' => ['nullable', 'in:strong_hire,hire,hold,no_hire'],
        ]);

        $interview = $application->interviews()->create([
            ...$validated,
            'interviewer_id' => $request->user()->id,
            'status' => isset($validated['score']) ? 'completed' : 'scheduled',
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $interview], 201);
    }

    public function createOffer(Request $request, Application $application): JsonResponse
    {
        $validated = $request->validate([
            'offered_salary' => ['required', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:10'],
            'start_date' => ['required', 'date'],
            'terms' => ['nullable', 'string'],
        ]);

        $offer = OfferLetter::create([
            ...$validated,
            'application_id' => $application->id,
            'status' => 'sent',
        ]);

        $application->update(['stage' => 'offer']);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $offer], 201);
    }
}
