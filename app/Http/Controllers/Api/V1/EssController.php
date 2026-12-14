<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Department;
use App\Models\Employee;
use App\Models\HelpdeskComment;
use App\Models\HelpdeskTicket;
use App\Models\HrPolicy;
use App\Models\KnowledgeBaseArticle;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\PolicyAcknowledgment;
use App\Models\ProfileChangeRequest;
use App\Models\PublicHoliday;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EssController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $employee = $user?->employee;
        $year = (int) now()->year;

        $balances = $employee
            ? LeaveBalance::with('leaveType:id,code,name_en,name_km,color')
                ->where('employee_id', $employee->id)
                ->where('year', $year)
                ->get()
            : collect();

        $myPendingLeaves = $employee
            ? LeaveRequest::with('leaveType:id,code,name_en,name_km,color')
                ->where('employee_id', $employee->id)
                ->whereIn('status', ['pending_manager', 'pending_hr'])
                ->orderByDesc('created_at')
                ->limit(5)
                ->get()
            : collect();

        $pendingApprovalsCount = LeaveRequest::whereIn('status', ['pending_manager', 'pending_hr'])->count();
        $openTicketsCount = $employee
            ? HelpdeskTicket::where('employee_id', $employee->id)->whereIn('status', ['open', 'in_progress'])->count()
            : HelpdeskTicket::whereIn('status', ['open', 'in_progress'])->count();

        $announcements = Announcement::orderByDesc('is_pinned')
            ->orderByDesc('published_at')
            ->limit(5)
            ->get();

        $upcomingHolidays = PublicHoliday::whereDate('holiday_date', '>=', today())
            ->orderBy('holiday_date')
            ->limit(5)
            ->get();

        $currentMonth = (int) now()->month;
        $celebrations = Employee::where('employment_status', 'active')
            ->where(function ($q) use ($currentMonth) {
                $q->whereMonth('date_of_birth', $currentMonth)
                    ->orWhereMonth('hire_date', $currentMonth);
            })
            ->limit(8)
            ->get(['id', 'employee_code', 'first_name', 'last_name', 'khmer_name', 'job_title', 'date_of_birth', 'hire_date']);

        return response()->json([
            'stats' => [
                'total_employees' => Employee::where('employment_status', '!=', 'terminated')->count(),
                'total_departments' => Department::where('is_active', true)->count(),
                'pending_leave_approvals' => $pendingApprovalsCount,
                'open_tickets' => $openTicketsCount,
            ],
            'leave_balances' => $balances,
            'my_pending_leaves' => $myPendingLeaves,
            'announcements' => $announcements,
            'upcoming_holidays' => $upcomingHolidays,
            'celebrations' => $celebrations,
        ]);
    }

    public function profileChangeRequests(Request $request): JsonResponse
    {
        $user = $request->user();
        $isHr = $user->hasPermission('employees.manage');
        $query = ProfileChangeRequest::with(['employee:id,employee_code,first_name,last_name,khmer_name', 'requester:id,name', 'reviewer:id,name']);

        if (! $isHr || $request->boolean('mine')) {
            $query->where('requested_by', $user->id);
        }

        return response()->json(['data' => $query->orderByDesc('created_at')->get()]);
    }

    public function submitProfileChange(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'requested_changes' => ['required', 'array', 'min:1'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $employee = $request->user()?->employee;
        if (! $employee) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $allowed = ['phone', 'address', 'khmer_name', 'national_id', 'passport_number'];
        $changes = collect($validated['requested_changes'])->only($allowed)->all();
        if (empty($changes)) {
            return response()->json(['message' => __('messages.ess.no_editable_fields')], 422);
        }

        $changeReq = ProfileChangeRequest::create([
            'employee_id' => $employee->id,
            'requested_by' => $request->user()->id,
            'requested_changes' => $changes,
            'reason' => $validated['reason'] ?? null,
            'status' => 'pending',
        ]);

        AuditLogService::record('created', $changeReq, null, $changeReq->toArray());

        return response()->json([
            'message' => __('messages.ess.profile_request_submitted'),
            'data' => $changeReq,
        ], 201);
    }

    public function reviewProfileChange(Request $request, ProfileChangeRequest $profileChangeRequest): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'in:approved,rejected'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        if ($profileChangeRequest->status !== 'pending') {
            return response()->json(['message' => __('messages.ess.already_reviewed')], 422);
        }

        $profileChangeRequest->update([
            'status' => $validated['status'],
            'reviewed_by' => $request->user()->id,
            'review_notes' => $validated['review_notes'] ?? null,
            'reviewed_at' => now(),
        ]);

        if ($validated['status'] === 'approved') {
            $employee = $profileChangeRequest->employee;
            $old = $employee->only(array_keys($profileChangeRequest->requested_changes));
            $employee->update($profileChangeRequest->requested_changes);
            AuditLogService::record('updated', $employee, $old, $profileChangeRequest->requested_changes);
        }

        return response()->json([
            'message' => $validated['status'] === 'approved'
                ? __('messages.ess.profile_request_approved')
                : __('messages.ess.profile_request_rejected'),
            'data' => $profileChangeRequest->fresh(),
        ]);
    }

    public function announcements(): JsonResponse
    {
        return response()->json([
            'data' => Announcement::with('publisher:id,name')
                ->orderByDesc('is_pinned')
                ->orderByDesc('published_at')
                ->get(),
        ]);
    }

    public function storeAnnouncement(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title_en' => ['required', 'string', 'max:200'],
            'title_km' => ['nullable', 'string', 'max:200'],
            'body_en' => ['required', 'string'],
            'body_km' => ['nullable', 'string'],
            'category' => ['nullable', 'in:general,policy,event,urgent'],
            'is_pinned' => ['boolean'],
        ]);

        $announcement = Announcement::create([
            ...$validated,
            'published_by' => $request->user()->id,
            'published_at' => now(),
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $announcement], 201);
    }

    public function policies(Request $request): JsonResponse
    {
        $employeeId = $request->user()?->employee?->id;
        $policies = HrPolicy::where('is_active', true)->orderByDesc('updated_at')->get();
        $ackedIds = $employeeId
            ? PolicyAcknowledgment::where('employee_id', $employeeId)->pluck('hr_policy_id')->all()
            : [];

        $data = $policies->map(fn ($p) => [
            ...$p->toArray(),
            'acknowledged' => in_array($p->id, $ackedIds, true),
        ]);

        return response()->json(['data' => $data]);
    }

    public function acknowledgePolicy(Request $request, HrPolicy $hrPolicy): JsonResponse
    {
        $employee = $request->user()?->employee;
        if (! $employee) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        PolicyAcknowledgment::firstOrCreate([
            'hr_policy_id' => $hrPolicy->id,
            'employee_id' => $employee->id,
        ]);

        return response()->json(['message' => __('messages.ess.policy_acknowledged')]);
    }

    public function knowledgeBase(Request $request): JsonResponse
    {
        $query = KnowledgeBaseArticle::where('is_published', true);

        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('title_en', 'like', "%{$search}%")
                    ->orWhere('title_km', 'like', "%{$search}%")
                    ->orWhere('content_en', 'like', "%{$search}%")
                    ->orWhere('content_km', 'like', "%{$search}%");
            });
        }
        if ($category = $request->string('category')->toString()) {
            $query->where('category', $category);
        }

        return response()->json(['data' => $query->orderByDesc('views_count')->get()]);
    }

    public function tickets(Request $request): JsonResponse
    {
        $user = $request->user();
        $isHr = $user->hasPermission('ess.manage');

        $query = HelpdeskTicket::with([
            'employee:id,employee_code,first_name,last_name,khmer_name',
            'assignee:id,name',
            'comments' => fn ($q) => $isHr ? $q->with('user:id,name') : $q->where('is_internal', false)->with('user:id,name'),
        ]);

        if (! $isHr || $request->boolean('mine')) {
            if (! $user->employee) {
                return response()->json(['data' => []]);
            }
            $query->where('employee_id', $user->employee->id);
        }
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return response()->json(['data' => $query->orderByDesc('created_at')->get()]);
    }

    public function storeTicket(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'in:payroll,leave,benefits,it,policy,general'],
            'priority' => ['nullable', 'in:low,medium,high,urgent'],
            'subject' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string'],
        ]);

        $employee = $request->user()?->employee;
        if (! $employee) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $ticket = HelpdeskTicket::create([
            'ticket_number' => 'HR-'.strtoupper(Str::random(6)),
            'employee_id' => $employee->id,
            'category' => $validated['category'],
            'priority' => $validated['priority'] ?? 'medium',
            'subject' => $validated['subject'],
            'description' => $validated['description'],
            'status' => 'open',
        ]);

        AuditLogService::record('created', $ticket, null, $ticket->toArray());

        return response()->json([
            'message' => __('messages.ess.ticket_created'),
            'data' => $ticket->load(['employee', 'comments']),
        ], 201);
    }

    public function updateTicket(Request $request, HelpdeskTicket $helpdeskTicket): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'in:open,in_progress,resolved,closed'],
            'priority' => ['sometimes', 'in:low,medium,high,urgent'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        if (($validated['status'] ?? null) === 'resolved' && ! $helpdeskTicket->resolved_at) {
            $validated['resolved_at'] = now();
        }

        $helpdeskTicket->update($validated);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $helpdeskTicket->fresh()]);
    }

    public function addTicketComment(Request $request, HelpdeskTicket $helpdeskTicket): JsonResponse
    {
        $user = $request->user();
        $isHr = $user->hasPermission('ess.manage');
        $isOwner = $user->employee && $helpdeskTicket->employee_id === $user->employee->id;

        if (! $isHr && ! $isOwner) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        $validated = $request->validate([
            'body' => ['required', 'string'],
            'is_internal' => ['boolean'],
        ]);

        $comment = HelpdeskComment::create([
            'helpdesk_ticket_id' => $helpdeskTicket->id,
            'user_id' => $user->id,
            'body' => $validated['body'],
            'is_internal' => $isHr ? ($validated['is_internal'] ?? false) : false,
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $comment->load('user:id,name')], 201);
    }
}
