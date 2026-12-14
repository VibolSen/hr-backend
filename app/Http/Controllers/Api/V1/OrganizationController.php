<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CostCenter;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Team;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function locations(): JsonResponse
    {
        return response()->json([
            'data' => Location::withCount(['departments', 'employees'])->orderBy('name')->get(),
        ]);
    }

    public function storeLocation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:locations,code'],
            'name' => ['required', 'string', 'max:150'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'currency' => ['nullable', 'string', 'max:10'],
            'is_active' => ['boolean'],
        ]);

        $location = Location::create($validated);
        AuditLogService::record('created', $location, null, $location->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $location], 201);
    }

    public function updateLocation(Request $request, Location $location): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:30', 'unique:locations,code,'.$location->id],
            'name' => ['sometimes', 'string', 'max:150'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'currency' => ['nullable', 'string', 'max:10'],
            'is_active' => ['boolean'],
        ]);

        $old = $location->toArray();
        $location->update($validated);
        AuditLogService::record('updated', $location, $old, $location->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $location]);
    }

    public function destroyLocation(Location $location): JsonResponse
    {
        $old = $location->toArray();
        $location->delete();
        AuditLogService::record('deleted', 'Location', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function costCenters(): JsonResponse
    {
        return response()->json([
            'data' => CostCenter::withCount('departments')->orderBy('code')->get(),
        ]);
    }

    public function storeCostCenter(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:cost_centers,code'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'annual_budget' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:10'],
            'is_active' => ['boolean'],
        ]);

        $cc = CostCenter::create($validated);
        AuditLogService::record('created', $cc, null, $cc->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $cc], 201);
    }

    public function updateCostCenter(Request $request, CostCenter $costCenter): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:30', 'unique:cost_centers,code,'.$costCenter->id],
            'name' => ['sometimes', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'annual_budget' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:10'],
            'is_active' => ['boolean'],
        ]);

        $old = $costCenter->toArray();
        $costCenter->update($validated);
        AuditLogService::record('updated', $costCenter, $old, $costCenter->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $costCenter]);
    }

    public function destroyCostCenter(CostCenter $costCenter): JsonResponse
    {
        $old = $costCenter->toArray();
        $costCenter->delete();
        AuditLogService::record('deleted', 'CostCenter', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function departments(): JsonResponse
    {
        $departments = Department::with(['parent:id,name,code', 'location:id,name,code', 'costCenter:id,name,code', 'head:id,name,email'])
            ->withCount(['teams', 'employees'])
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $departments]);
    }

    public function storeDepartment(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:departments,code'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:departments,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'cost_center_id' => ['nullable', 'integer', 'exists:cost_centers,id'],
            'head_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'is_active' => ['boolean'],
        ]);

        $dept = Department::create($validated);
        AuditLogService::record('created', $dept, null, $dept->toArray());

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $dept->load(['parent:id,name', 'location:id,name', 'costCenter:id,name', 'head:id,name']),
        ], 201);
    }

    public function updateDepartment(Request $request, Department $department): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:30', 'unique:departments,code,'.$department->id],
            'name' => ['sometimes', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', 'integer', 'exists:departments,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'cost_center_id' => ['nullable', 'integer', 'exists:cost_centers,id'],
            'head_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'is_active' => ['boolean'],
        ]);

        $old = $department->toArray();
        $department->update($validated);
        AuditLogService::record('updated', $department, $old, $department->toArray());

        return response()->json([
            'message' => __('messages.crud.updated'),
            'data' => $department->load(['parent:id,name', 'location:id,name', 'costCenter:id,name', 'head:id,name']),
        ]);
    }

    public function destroyDepartment(Department $department): JsonResponse
    {
        $old = $department->toArray();
        $department->delete();
        AuditLogService::record('deleted', 'Department', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function teams(): JsonResponse
    {
        return response()->json([
            'data' => Team::with(['department:id,name,code', 'lead:id,name,email'])
                ->withCount('employees')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storeTeam(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:teams,code'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'lead_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'is_active' => ['boolean'],
        ]);

        $team = Team::create($validated);
        AuditLogService::record('created', $team, null, $team->toArray());

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $team->load(['department:id,name', 'lead:id,name']),
        ], 201);
    }

    public function updateTeam(Request $request, Team $team): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['sometimes', 'string', 'max:30', 'unique:teams,code,'.$team->id],
            'name' => ['sometimes', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
            'department_id' => ['sometimes', 'integer', 'exists:departments,id'],
            'lead_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'is_active' => ['boolean'],
        ]);

        $old = $team->toArray();
        $team->update($validated);
        AuditLogService::record('updated', $team, $old, $team->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $team]);
    }

    public function destroyTeam(Team $team): JsonResponse
    {
        $old = $team->toArray();
        $team->delete();
        AuditLogService::record('deleted', 'Team', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function orgChart(): JsonResponse
    {
        $employees = Employee::with(['department:id,name,code', 'location:id,name', 'team:id,name'])
            ->where('employment_status', '!=', 'terminated')
            ->get(['id', 'employee_code', 'first_name', 'last_name', 'khmer_name', 'job_title', 'grade', 'department_id', 'team_id', 'location_id', 'manager_id', 'avatar_path', 'email']);

        $byManager = $employees->groupBy(fn ($e) => $e->manager_id ?? 0);

        $buildTree = function (int $managerId) use (&$buildTree, $byManager): array {
            return ($byManager->get($managerId) ?? collect())->map(function (Employee $emp) use (&$buildTree) {
                return [
                    'id' => $emp->id,
                    'employee_code' => $emp->employee_code,
                    'full_name' => $emp->full_name,
                    'khmer_name' => $emp->khmer_name,
                    'job_title' => $emp->job_title,
                    'grade' => $emp->grade,
                    'email' => $emp->email,
                    'department' => $emp->department?->name,
                    'location' => $emp->location?->name,
                    'children' => $buildTree($emp->id),
                ];
            })->values()->all();
        };

        $departments = Department::with(['head:id,name', 'location:id,name', 'teams:id,department_id,name'])
            ->withCount('employees')
            ->get();

        return response()->json([
            'reporting_tree' => $buildTree(0),
            'departments' => $departments,
        ]);
    }
}
