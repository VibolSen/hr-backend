<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Candidate;
use App\Models\Interview;
use App\Models\JobPosting;
use App\Models\JobRequisition;
use App\Models\OfferLetter;
use App\Models\RecruitmentReferral;
use App\Models\TalentPoolEntry;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class RecruitmentController extends Controller
{
    public function publicCareers(): JsonResponse
    {
        return response()->json([
            'data' => JobPosting::where('status', 'open')->orderByDesc('published_at')->get(),
        ]);
    }

    public function publicApply(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'job_posting_id' => ['required', 'integer', 'exists:job_postings,id'],
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'resume' => ['nullable', 'file', 'mimes:pdf,doc,docx', 'max:5120'],
        ]);

        $posting = JobPosting::findOrFail($validated['job_posting_id']);
        if ($posting->status !== 'open') {
            return response()->json(['message' => __('messages.careers.posting_closed')], 422);
        }

        $resumePath = null;
        if ($request->hasFile('resume')) {
            $disk = config('filesystems.default', 'minio');
            $file = $request->file('resume');
            $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
            $filename = 'cv_'.Str::random(12).'.'.$ext;
            Storage::disk($disk)->putFileAs("resumes/{$posting->id}", $file, $filename);
            $resumePath = "resumes/{$posting->id}/{$filename}";
        }

        $candidate = Candidate::where('email', $validated['email'])->first();
        if (! $candidate) {
            $candidate = Candidate::create([
                'full_name' => $validated['full_name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'source' => 'career_page',
                'resume_path' => $resumePath,
            ]);
        } elseif ($resumePath && ! $candidate->resume_path) {
            $candidate->update(['resume_path' => $resumePath]);
        }

        $application = Application::firstOrCreate(
            [
                'job_posting_id' => $posting->id,
                'candidate_id' => $candidate->id,
            ],
            [
                'stage' => 'screening',
                'notes' => $validated['notes'] ?? null,
            ]
        );

        return response()->json([
            'message' => __('messages.careers.applied'),
            'data' => [
                'id' => $application->id,
                'stage' => $application->stage,
                'candidate' => [
                    'id' => $candidate->id,
                    'full_name' => $candidate->full_name,
                    'email' => $candidate->email,
                    'has_resume' => (bool) $candidate->resume_path,
                ],
            ],
        ], 201);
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

    public function updateRequisition(Request $request, JobRequisition $jobRequisition): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:180'],
            'headcount' => ['sometimes', 'integer', 'min:1'],
            'employment_type' => ['sometimes', 'in:full_time,part_time,contract,intern'],
            'justification' => ['sometimes', 'nullable', 'string'],
        ]);

        $old = $jobRequisition->toArray();
        $jobRequisition->update($validated);
        AuditLogService::record('updated', $jobRequisition, $old, $jobRequisition->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $jobRequisition->fresh()]);
    }

    public function destroyRequisition(JobRequisition $jobRequisition): JsonResponse
    {
        $old = $jobRequisition->toArray();
        $jobRequisition->delete();
        AuditLogService::record('deleted', $jobRequisition, $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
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

    public function printOffer(OfferLetter $offerLetter): Response
    {
        $offerLetter->load('application.candidate', 'application.jobPosting');
        $cand = e($offerLetter->application?->candidate?->full_name ?? 'Candidate');
        $role = e($offerLetter->application?->jobPosting?->title_en ?? 'Role');
        $salary = e((string) $offerLetter->offered_salary);
        $cur = e($offerLetter->currency ?? 'USD');
        $start = e($offerLetter->start_date?->format('Y-m-d') ?? '-');

        $html = <<<HTML
<!doctype html>
<html>
<head><meta charset="utf-8" /><title>Offer Letter - {$cand}</title>
<style>body{font-family:system-ui,sans-serif;margin:40px;color:#0f172a}.card{max-width:720px;margin:0 auto;border:1px solid #cbd5e1;border-radius:16px;padding:32px}@media print{.no-print{display:none}}</style>
</head>
<body>
<div class="card">
  <div style="display:flex;justify-content:space-between;align-items:center;border-bottom:2px solid #2563eb;padding-bottom:14px;margin-bottom:20px;">
    <h1 style="margin:0;font-size:20px;color:#1e3a8a;">HRM System — Official Offer Letter</h1>
    <button class="no-print" onclick="window.print()" style="padding:8px 14px;background:#2563eb;color:#fff;border:none;border-radius:8px;cursor:pointer;">Print / Save PDF</button>
  </div>
  <p>Dear <strong>{$cand}</strong>,</p>
  <p>We are pleased to offer you the position of <strong>{$role}</strong> starting on <strong>{$start}</strong>.</p>
  <p><strong>Compensation:</strong> {$salary} {$cur} per month.</p>
  <p style="margin-top:32px;">Sincerely,<br/><strong>Human Resources Department</strong></p>
</div>
</body>
</html>
HTML;

        return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }

    // Task 47: Talent Pool & Agency / Employee Referrals
    public function talentPool(): JsonResponse
    {
        return response()->json([
            'data' => TalentPoolEntry::with('candidate:id,full_name,email,phone,source')->orderByDesc('created_at')->get(),
        ]);
    }

    public function storeTalentPool(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'candidate_id' => ['required', 'integer', 'exists:candidates,id'],
            'skills_tags' => ['nullable', 'array'],
            'availability_status' => ['nullable', 'in:available,passive,contacted,hired'],
            'notes' => ['nullable', 'string'],
        ]);

        $entry = TalentPoolEntry::updateOrCreate(
            ['candidate_id' => $validated['candidate_id']],
            [
                'skills_tags' => $validated['skills_tags'] ?? [],
                'availability_status' => $validated['availability_status'] ?? 'available',
                'notes' => $validated['notes'] ?? null,
                'added_by' => $request->user()->id,
            ]
        );

        return response()->json(['message' => __('messages.crud.created'), 'data' => $entry->load('candidate')], 201);
    }

    public function destroyTalentPool(TalentPoolEntry $talentPoolEntry): JsonResponse
    {
        $talentPoolEntry->delete();

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function referrals(Request $request): JsonResponse
    {
        $user = $request->user();
        $query = RecruitmentReferral::with([
            'candidate:id,full_name,email',
            'jobPosting:id,title_en,title_km',
            'referrer:id,employee_code,first_name,last_name',
        ]);

        if (! $user->hasPermission('employees.manage')) {
            if (! $user->employee) {
                return response()->json(['data' => []]);
            }
            $query->where('referrer_employee_id', $user->employee->id);
        }

        return response()->json(['data' => $query->orderByDesc('created_at')->get()]);
    }

    public function storeReferral(Request $request): JsonResponse
    {
        $canManage = $request->user()->hasPermission('employees.manage');
        $validated = $request->validate([
            'job_posting_id' => ['nullable', 'integer', 'exists:job_postings,id'],
            'candidate_name' => ['required', 'string', 'max:150'],
            'candidate_email' => ['required', 'email', 'max:191'],
            'referral_type' => ['required', 'in:employee,agency'],
            'agency_name' => ['nullable', 'string', 'max:150'],
            'bonus_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $referralType = $canManage ? $validated['referral_type'] : 'employee';
        $agencyName = ($canManage && $referralType === 'agency') ? ($validated['agency_name'] ?? null) : null;
        $bonusAmount = $canManage ? ($validated['bonus_amount'] ?? 250) : 250;

        $candidate = Candidate::firstOrCreate(
            ['email' => $validated['candidate_email']],
            [
                'full_name' => $validated['candidate_name'],
                'source' => $referralType === 'agency' ? 'agency' : 'referral',
            ]
        );

        $referral = RecruitmentReferral::create([
            'job_posting_id' => $validated['job_posting_id'] ?? null,
            'candidate_id' => $candidate->id,
            'referrer_employee_id' => $request->user()->employee?->id,
            'agency_name' => $agencyName,
            'referral_type' => $referralType,
            'bonus_amount' => $bonusAmount,
            'status' => 'submitted',
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $referral->load(['candidate', 'jobPosting'])], 201);
    }

    public function updateReferral(Request $request, RecruitmentReferral $recruitmentReferral): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:submitted,interviewing,hired,bonus_paid,rejected'],
            'bonus_amount' => ['sometimes', 'numeric', 'min:0'],
        ]);

        $recruitmentReferral->update([
            ...$validated,
            'bonus_paid_at' => $validated['status'] === 'bonus_paid' ? now() : $recruitmentReferral->bonus_paid_at,
        ]);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $recruitmentReferral->fresh()]);
    }
}
