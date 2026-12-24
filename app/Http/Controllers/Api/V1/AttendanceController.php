<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Models\Employee;
use App\Models\GeoFence;
use App\Models\OvertimeRequest;
use App\Models\Shift;
use App\Models\ShiftAssignment;
use App\Models\Timesheet;
use App\Services\AuditLogService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function geoFences(): JsonResponse
    {
        return response()->json(['data' => GeoFence::with('location:id,name')->get()]);
    }

    public function storeGeoFence(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['nullable', 'integer', 'min:10', 'max:50000'],
        ]);

        $fence = GeoFence::create($validated);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $fence], 201);
    }

    public function logs(Request $request): JsonResponse
    {
        $user = $request->user();
        $canViewAll = $user->hasPermission('employees.manage') || $user->hasPermission('leave.approve');
        $query = AttendanceLog::with('employee:id,employee_code,first_name,last_name,khmer_name,department_id');

        if (! $canViewAll || $request->boolean('mine')) {
            if (! $user->employee) {
                return response()->json(['data' => [], 'current_page' => 1, 'last_page' => 1, 'total' => 0, 'per_page' => 20]);
            }
            $query->where('employee_id', $user->employee->id);
        }
        if ($date = $request->string('date')->toString()) {
            $query->whereDate('work_date', $date);
        }
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }
        if ($search = $request->string('search')->trim()->toString()) {
            $query->whereHas('employee', function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('employee_code', 'like', "%{$search}%");
            });
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 100);

        return response()->json($query->orderByDesc('work_date')->paginate($perPage));
    }

    public function clockIn(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'source' => ['nullable', 'in:web,mobile,biometric'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $canImpersonate = $request->user()->hasPermission('employees.manage');
        $employee = ($canImpersonate && isset($validated['employee_id']))
            ? Employee::findOrFail($validated['employee_id'])
            : $request->user()?->employee;

        if (! $employee) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $geoVerified = false;
        if (isset($validated['latitude'], $validated['longitude'])) {
            $geoVerified = $this->isWithinAnyGeoFence((float) $validated['latitude'], (float) $validated['longitude']);
        }

        $now = now();
        $shiftStart = Carbon::today()->setTime(9, 0);
        $lateMinutes = $now->gt($shiftStart->copy()->addMinutes(15))
            ? (int) $shiftStart->diffInMinutes($now)
            : 0;

        $log = AttendanceLog::updateOrCreate(
            ['employee_id' => $employee->id, 'work_date' => $now->toDateString()],
            [
                'clock_in_at' => $now,
                'source' => $validated['source'] ?? 'web',
                'clock_in_lat' => $validated['latitude'] ?? null,
                'clock_in_lng' => $validated['longitude'] ?? null,
                'geo_verified' => $geoVerified,
                'late_minutes' => $lateMinutes,
                'status' => $lateMinutes > 0 ? 'late' : 'present',
                'notes' => $validated['notes'] ?? null,
            ]
        );

        AuditLogService::record('clock_in', $log, null, $log->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $log], 201);
    }

    public function clockOut(Request $request): JsonResponse
    {
        $employee = $request->user()?->employee;
        if (! $employee) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $log = AttendanceLog::where('employee_id', $employee->id)
            ->whereDate('work_date', today())
            ->first();

        if (! $log || ! $log->clock_in_at) {
            return response()->json(['message' => __('messages.attendance.no_clock_in')], 422);
        }

        $now = now();
        $workedMinutes = (int) $log->clock_in_at->diffInMinutes($now);
        $log->update([
            'clock_out_at' => $now,
            'worked_minutes' => $workedMinutes,
        ]);

        AuditLogService::record('clock_out', $log, null, $log->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $log->fresh()]);
    }

    public function exceptions(Request $request): JsonResponse
    {
        $user = $request->user();
        $canViewAll = $user->hasPermission('employees.manage') || $user->hasPermission('leave.approve');

        $query = AttendanceLog::with('employee:id,employee_code,first_name,last_name,khmer_name')
            ->where(function ($q) {
                $q->where('late_minutes', '>', 0)
                    ->orWhereIn('status', ['late', 'missing_punch', 'absent'])
                    ->orWhere(fn ($q2) => $q2->whereNotNull('clock_in_at')->whereNull('clock_out_at')->whereDate('work_date', '<', today()));
            });

        if (! $canViewAll) {
            if (! $user->employee) {
                return response()->json(['data' => []]);
            }
            $query->where('employee_id', $user->employee->id);
        }

        return response()->json(['data' => $query->orderByDesc('work_date')->limit(100)->get()]);
    }

    public function shifts(): JsonResponse
    {
        return response()->json([
            'shifts' => Shift::orderBy('code')->get(),
            'assignments' => ShiftAssignment::with(['employee:id,employee_code,first_name,last_name,khmer_name', 'shift:id,code,name_en,name_km,start_time,end_time'])->orderByDesc('start_date')->get(),
        ]);
    }

    public function storeShift(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:30', 'unique:shifts,code'],
            'name_en' => ['required', 'string', 'max:120'],
            'name_km' => ['nullable', 'string', 'max:120'],
            'start_time' => ['required', 'string'],
            'end_time' => ['required', 'string'],
            'break_minutes' => ['nullable', 'integer', 'min:0'],
            'grace_minutes' => ['nullable', 'integer', 'min:0'],
            'is_overnight' => ['boolean'],
        ]);

        $shift = Shift::create($validated);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $shift], 201);
    }

    public function assignShift(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'rotation_pattern' => ['nullable', 'in:fixed,weekly,biweekly'],
        ]);

        $assignment = ShiftAssignment::create($validated);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $assignment->load(['employee', 'shift'])], 201);
    }

    public function overtimeRequests(Request $request): JsonResponse
    {
        $user = $request->user();
        $canViewAll = $user->hasPermission('employees.manage') || $user->hasPermission('leave.approve');
        $query = OvertimeRequest::with('employee:id,employee_code,first_name,last_name,khmer_name');

        if (! $canViewAll) {
            if (! $user->employee) {
                return response()->json(['data' => []]);
            }
            $query->where('employee_id', $user->employee->id);
        }

        return response()->json(['data' => $query->orderByDesc('work_date')->get()]);
    }

    public function storeOvertime(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'work_date' => ['required', 'date'],
            'hours' => ['required', 'numeric', 'min:0.5', 'max:16'],
            'rate_multiplier' => ['nullable', 'numeric', 'min:1', 'max:3'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $employee = $request->user()?->employee;
        if (! $employee) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $ot = OvertimeRequest::create([
            ...$validated,
            'employee_id' => $employee->id,
            'rate_multiplier' => $validated['rate_multiplier'] ?? 1.5,
        ]);

        return response()->json(['message' => __('messages.crud.created'), 'data' => $ot], 201);
    }

    public function decideOvertime(Request $request, OvertimeRequest $overtimeRequest): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:approved,rejected']]);
        $overtimeRequest->update([
            'status' => $validated['status'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
        AuditLogService::record($validated['status'], $overtimeRequest, null, $overtimeRequest->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $overtimeRequest]);
    }

    public function timesheets(Request $request): JsonResponse
    {
        $user = $request->user();
        $canViewAll = $user->hasPermission('employees.manage') || $user->hasPermission('leave.approve');
        $query = Timesheet::with(['employee:id,employee_code,first_name,last_name,khmer_name', 'entries']);

        if (! $canViewAll) {
            if (! $user->employee) {
                return response()->json(['data' => []]);
            }
            $query->where('employee_id', $user->employee->id);
        }

        return response()->json(['data' => $query->orderByDesc('week_start')->get()]);
    }

    public function storeTimesheet(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'week_start' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
            'entries' => ['required', 'array', 'min:1'],
            'entries.*.entry_date' => ['required', 'date'],
            'entries.*.project_code' => ['required', 'string', 'max:50'],
            'entries.*.task_description' => ['required', 'string', 'max:255'],
            'entries.*.hours' => ['required', 'numeric', 'min:0.25', 'max:24'],
            'entries.*.is_billable' => ['boolean'],
        ]);

        $employee = $request->user()?->employee;
        if (! $employee) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $weekStart = Carbon::parse($validated['week_start'])->startOfWeek();
        $weekEnd = $weekStart->copy()->endOfWeek();
        $totalHours = collect($validated['entries'])->sum('hours');

        $timesheet = Timesheet::updateOrCreate(
            ['employee_id' => $employee->id, 'week_start' => $weekStart->toDateString()],
            [
                'week_end' => $weekEnd->toDateString(),
                'total_hours' => $totalHours,
                'status' => 'submitted',
                'submitted_at' => now(),
                'notes' => $validated['notes'] ?? null,
            ]
        );

        $timesheet->entries()->delete();
        foreach ($validated['entries'] as $entry) {
            $timesheet->entries()->create([
                ...$entry,
                'is_billable' => $entry['is_billable'] ?? true,
            ]);
        }

        return response()->json(['message' => __('messages.crud.created'), 'data' => $timesheet->load('entries')], 201);
    }

    public function decideTimesheet(Request $request, Timesheet $timesheet): JsonResponse
    {
        $validated = $request->validate(['status' => ['required', 'in:approved,rejected']]);
        $timesheet->update([
            'status' => $validated['status'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
        AuditLogService::record($validated['status'], $timesheet, null, $timesheet->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $timesheet]);
    }

    private function isWithinAnyGeoFence(float $lat, float $lng): bool
    {
        $fences = GeoFence::where('is_active', true)->get();
        foreach ($fences as $fence) {
            $dist = $this->haversineMeters($lat, $lng, $fence->latitude, $fence->longitude);
            if ($dist <= $fence->radius_meters) {
                return true;
            }
        }

        return false;
    }

    private function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000;
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLon / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
