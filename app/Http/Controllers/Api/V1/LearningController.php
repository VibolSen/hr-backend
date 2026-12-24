<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Certification;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\EmployeeSkill;
use App\Models\IndividualDevelopmentPlan;
use App\Models\LearningBudget;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LearningController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        $empId = $request->user()?->employee?->id;
        $courses = Course::withCount('enrollments')->where('is_active', true)->orderBy('code')->get();
        $myEnrollments = $empId
            ? CourseEnrollment::with('course')->where('employee_id', $empId)->get()
            : collect();

        $skills = EmployeeSkill::with(['employee:id,employee_code,first_name,last_name', 'skill:id,name,category'])->get();
        $skillGaps = $skills->filter(fn ($s) => $s->current_level < $s->target_level)->values();

        return response()->json([
            'courses' => $courses,
            'my_enrollments' => $myEnrollments,
            'idps' => IndividualDevelopmentPlan::with('employee:id,first_name,last_name,khmer_name')->orderByDesc('created_at')->get(),
            'certifications' => Certification::with('employee:id,first_name,last_name,khmer_name')->orderBy('expiry_date')->get(),
            'skill_gaps' => $skillGaps,
            'budgets' => LearningBudget::with('department:id,name')->get(),
        ]);
    }

    public function enroll(Request $request, Course $course): JsonResponse
    {
        $emp = $request->user()?->employee;
        if (! $emp) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $enrollment = CourseEnrollment::firstOrCreate(
            ['course_id' => $course->id, 'employee_id' => $emp->id],
            ['status' => 'enrolled', 'progress_percent' => 0]
        );

        return response()->json(['message' => __('messages.crud.created'), 'data' => $enrollment], 201);
    }

    public function updateProgress(Request $request, CourseEnrollment $courseEnrollment): JsonResponse
    {
        $user = $request->user();
        $isOwner = $user->employee && $courseEnrollment->employee_id === $user->employee->id;
        if (! $isOwner && ! $user->hasPermission('employees.manage')) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        $validated = $request->validate(['progress_percent' => ['required', 'integer', 'min:0', 'max:100']]);
        $done = $validated['progress_percent'] >= 100;
        $courseEnrollment->update([
            'progress_percent' => $validated['progress_percent'],
            'status' => $done ? 'completed' : 'in_progress',
            'completed_at' => $done ? now() : null,
        ]);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $courseEnrollment->fresh()]);
    }

    public function storeIdp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'target_skills' => ['required', 'string'],
            'target_date' => ['nullable', 'date'],
        ]);

        $emp = $request->user()?->employee;
        if (! $emp) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $idp = IndividualDevelopmentPlan::create([...$validated, 'employee_id' => $emp->id]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $idp], 201);
    }

    public function storeCertification(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'name' => ['required', 'string', 'max:180'],
            'issuing_org' => ['nullable', 'string', 'max:150'],
            'issued_date' => ['required', 'date'],
            'expiry_date' => ['nullable', 'date'],
        ]);

        $empId = ($request->user()->hasPermission('employees.manage') && isset($validated['employee_id']))
            ? $validated['employee_id']
            : $request->user()?->employee?->id;

        if (! $empId) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $cert = Certification::create([...$validated, 'employee_id' => $empId]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $cert], 201);
    }

    public function storeCourse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:courses,code'],
            'title_en' => ['required', 'string', 'max:180'],
            'title_km' => ['nullable', 'string', 'max:180'],
            'provider' => ['nullable', 'string', 'max:120'],
            'delivery_type' => ['nullable', 'in:online,in_person,hybrid,self_paced'],
            'duration_hours' => ['nullable', 'integer', 'min:1'],
            'cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $course = Course::create([
            ...$validated,
            'provider' => $validated['provider'] ?? 'Internal Academy',
            'delivery_type' => $validated['delivery_type'] ?? 'online',
            'duration_hours' => $validated['duration_hours'] ?? 4,
            'cost' => $validated['cost'] ?? 0,
            'is_active' => true,
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $course], 201);
    }

    public function updateCourse(Request $request, Course $course): JsonResponse
    {
        $validated = $request->validate([
            'title_en' => ['sometimes', 'required', 'string', 'max:180'],
            'title_km' => ['sometimes', 'nullable', 'string', 'max:180'],
            'provider' => ['sometimes', 'nullable', 'string', 'max:120'],
            'duration_hours' => ['sometimes', 'integer', 'min:1'],
            'cost' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $course->update($validated);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $course->fresh()]);
    }

    public function destroyCourse(Course $course): JsonResponse
    {
        $course->delete();

        return response()->json(['message' => __('messages.crud.deleted')]);
    }
}
