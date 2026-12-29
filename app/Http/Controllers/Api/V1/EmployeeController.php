<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CustomFieldDefinition;
use App\Models\CustomFieldValue;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeContact;
use App\Models\EmployeeDependent;
use App\Models\EmployeeDocument;
use App\Models\EmploymentHistory;
use App\Models\Location;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class EmployeeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Employee::with(['department:id,name,code', 'team:id,name', 'location:id,name,code', 'manager:id,first_name,last_name,employee_code']);

        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('employee_code', 'like', "%{$search}%")
                    ->orWhere('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('khmer_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('job_title', 'like', "%{$search}%");
            });
        }

        if ($deptId = $request->integer('department_id')) {
            $query->where('department_id', $deptId);
        }
        if ($locId = $request->integer('location_id')) {
            $query->where('location_id', $locId);
        }
        if ($status = $request->string('status')->toString()) {
            $query->where('employment_status', $status);
        }

        $perPage = min(max($request->integer('per_page', 20), 1), 100);
        $employees = $query->orderBy('employee_code')->paginate($perPage);

        return response()->json($employees);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'employee_code' => ['required', 'string', 'max:30', 'unique:employees,employee_code'],
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'khmer_name' => ['nullable', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191', 'unique:employees,email'],
            'phone' => ['nullable', 'string', 'max:40'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'max:20'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'national_id' => ['nullable', 'string', 'max:80'],
            'passport_number' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'job_title' => ['required', 'string', 'max:150'],
            'grade' => ['nullable', 'string', 'max:40'],
            'employment_type' => ['nullable', 'in:full_time,part_time,contract,intern'],
            'employment_status' => ['nullable', 'in:active,probation,on_leave,terminated'],
            'hire_date' => ['required', 'date'],
            'probation_end_date' => ['nullable', 'date'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'cost_center_id' => ['nullable', 'integer', 'exists:cost_centers,id'],
            'manager_id' => ['nullable', 'integer', 'exists:employees,id'],
            'custom_fields' => ['nullable', 'array'],
        ]);

        $employee = DB::transaction(function () use ($validated, $request) {
            $customFields = $validated['custom_fields'] ?? [];
            unset($validated['custom_fields']);

            $employee = Employee::create($validated);

            EmploymentHistory::create([
                'employee_id' => $employee->id,
                'change_type' => 'hire',
                'job_title' => $employee->job_title,
                'grade' => $employee->grade,
                'department_id' => $employee->department_id,
                'location_id' => $employee->location_id,
                'effective_date' => $employee->hire_date,
                'notes' => 'Initial hire record',
                'recorded_by' => $request->user()?->id,
            ]);

            $this->syncCustomFields($employee, $customFields);
            AuditLogService::record('created', $employee, null, $employee->toArray());

            return $employee;
        });

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $employee->load(['department', 'team', 'location', 'costCenter', 'manager', 'customFieldValues.definition']),
        ], 201);
    }

    public function show(Employee $employee): JsonResponse
    {
        $employee->load([
            'user:id,name,email,locale,status',
            'department:id,name,code',
            'team:id,name,code',
            'location:id,name,code',
            'costCenter:id,name,code',
            'manager:id,employee_code,first_name,last_name,job_title',
            'directReports:id,employee_code,first_name,last_name,job_title,manager_id',
            'contacts',
            'documents',
            'employmentHistories.department:id,name',
            'employmentHistories.location:id,name',
            'customFieldValues.definition',
        ]);

        return response()->json(['data' => $employee]);
    }

    public function update(Request $request, Employee $employee): JsonResponse
    {
        $validated = $request->validate([
            'employee_code' => ['sometimes', 'string', 'max:30', 'unique:employees,employee_code,'.$employee->id],
            'first_name' => ['sometimes', 'string', 'max:100'],
            'last_name' => ['sometimes', 'string', 'max:100'],
            'khmer_name' => ['nullable', 'string', 'max:150'],
            'email' => ['sometimes', 'email', 'max:191', 'unique:employees,email,'.$employee->id],
            'phone' => ['nullable', 'string', 'max:40'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'max:20'],
            'nationality' => ['nullable', 'string', 'max:80'],
            'national_id' => ['nullable', 'string', 'max:80'],
            'passport_number' => ['nullable', 'string', 'max:80'],
            'address' => ['nullable', 'string', 'max:255'],
            'job_title' => ['sometimes', 'string', 'max:150'],
            'grade' => ['nullable', 'string', 'max:40'],
            'employment_type' => ['sometimes', 'in:full_time,part_time,contract,intern'],
            'employment_status' => ['sometimes', 'in:active,probation,on_leave,terminated'],
            'hire_date' => ['sometimes', 'date'],
            'probation_end_date' => ['nullable', 'date'],
            'termination_date' => ['nullable', 'date'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'team_id' => ['nullable', 'integer', 'exists:teams,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'cost_center_id' => ['nullable', 'integer', 'exists:cost_centers,id'],
            'manager_id' => ['nullable', 'integer', 'exists:employees,id'],
            'custom_fields' => ['nullable', 'array'],
        ]);

        if (array_key_exists('manager_id', $validated) && $validated['manager_id'] !== null) {
            $newManagerId = (int) $validated['manager_id'];
            if ($newManagerId === $employee->id) {
                return response()->json(['message' => __('messages.crud.validation_failed')], 422);
            }
            // Prevent circular reporting chain
            $cursor = Employee::find($newManagerId);
            $visited = [$employee->id];
            while ($cursor && $cursor->manager_id) {
                if (in_array((int) $cursor->manager_id, $visited, true)) {
                    return response()->json(['message' => __('messages.crud.validation_failed')], 422);
                }
                $visited[] = (int) $cursor->id;
                $cursor = Employee::find($cursor->manager_id);
            }
        }

        $old = $employee->toArray();
        $customFields = $validated['custom_fields'] ?? null;
        unset($validated['custom_fields']);

        $employee->update($validated);

        if ($customFields !== null) {
            $this->syncCustomFields($employee, $customFields);
        }

        AuditLogService::record('updated', $employee, $old, $employee->fresh()->toArray());

        return response()->json([
            'message' => __('messages.crud.updated'),
            'data' => $employee->fresh()->load(['department', 'team', 'location', 'customFieldValues.definition']),
        ]);
    }

    public function destroy(Employee $employee): JsonResponse
    {
        $old = $employee->toArray();
        $employee->delete();
        AuditLogService::record('deleted', $employee, $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function addContact(Request $request, Employee $employee): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'relationship' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:191'],
            'address' => ['nullable', 'string', 'max:255'],
            'is_primary' => ['boolean'],
        ]);

        $contact = $employee->contacts()->create($validated);
        AuditLogService::record('created', $contact, null, $contact->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $contact], 201);
    }

    public function deleteContact(Employee $employee, EmployeeContact $contact): JsonResponse
    {
        abort_unless($contact->employee_id === $employee->id, 404);
        $old = $contact->toArray();
        $contact->delete();
        AuditLogService::record('deleted', 'EmployeeContact', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function addHistory(Request $request, Employee $employee): JsonResponse
    {
        $validated = $request->validate([
            'change_type' => ['required', 'in:hire,promotion,transfer,grade_change,status_change'],
            'job_title' => ['required', 'string', 'max:150'],
            'grade' => ['nullable', 'string', 'max:40'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'effective_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        $history = $employee->employmentHistories()->create([
            ...$validated,
            'recorded_by' => $request->user()?->id,
        ]);

        $employee->update(array_filter([
            'job_title' => $validated['job_title'],
            'grade' => $validated['grade'] ?? $employee->grade,
            'department_id' => $validated['department_id'] ?? $employee->department_id,
            'location_id' => $validated['location_id'] ?? $employee->location_id,
        ], fn ($v) => $v !== null));

        AuditLogService::record('created', $history, null, $history->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $history], 201);
    }

    public function uploadDocument(Request $request, Employee $employee): JsonResponse
    {
        $validated = $request->validate([
            'document_type' => ['required', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:150'],
            'expiry_date' => ['nullable', 'date'],
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:10240'],
        ]);

        $file = $request->file('file');
        $disk = config('filesystems.default', 'minio');
        $path = $file->store("employees/{$employee->id}/documents", $disk);

        $doc = EmployeeDocument::create([
            'employee_id' => $employee->id,
            'document_type' => $validated['document_type'],
            'title' => $validated['title'],
            'file_path' => $path,
            'mime_type' => $file->getClientMimeType(),
            'file_size' => $file->getSize(),
            'expiry_date' => $validated['expiry_date'] ?? null,
            'uploaded_by' => $request->user()?->id,
        ]);

        AuditLogService::record('created', $doc, null, $doc->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $doc], 201);
    }

    public function viewDocument(Request $request, Employee $employee, EmployeeDocument $employeeDocument): Response|JsonResponse
    {
        abort_unless($employeeDocument->employee_id === $employee->id, 404);
        $user = $request->user();
        $allowed = $user->hasPermission('employees.manage') || ($user->employee && $user->employee->id === $employee->id);
        abort_unless($allowed, 403, __('messages.auth.forbidden'));

        $disk = Storage::disk(config('filesystems.default', 'minio'));
        if (! $employeeDocument->file_path || ! $disk->exists($employeeDocument->file_path)) {
            return response()->json(['message' => __('messages.crud.not_found')], 404);
        }

        $contents = $disk->get($employeeDocument->file_path);
        $mime = $employeeDocument->mime_type ?: ($disk->mimeType($employeeDocument->file_path) ?: 'application/octet-stream');
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($employeeDocument->file_path)) ?: 'document';

        return response($contents, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => "inline; filename=\"{$safeName}\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function customFields(): JsonResponse
    {
        return response()->json([
            'data' => CustomFieldDefinition::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function storeCustomField(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'field_key' => ['required', 'string', 'max:80', 'alpha_dash', 'unique:custom_field_definitions,field_key'],
            'label_en' => ['required', 'string', 'max:120'],
            'label_km' => ['nullable', 'string', 'max:120'],
            'field_type' => ['required', 'in:text,number,date,select,boolean'],
            'options' => ['nullable', 'array'],
            'is_required' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $field = CustomFieldDefinition::create($validated);
        AuditLogService::record('created', $field, null, $field->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $field], 201);
    }

    public function destroyCustomField(CustomFieldDefinition $customField): JsonResponse
    {
        $old = $customField->toArray();
        $customField->delete();
        AuditLogService::record('deleted', 'CustomFieldDefinition', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function bulkImport(Request $request): JsonResponse
    {
        $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:500'],
            'dry_run' => ['boolean'],
        ]);

        $dryRun = $request->boolean('dry_run', false);
        $deptByCode = Department::pluck('id', 'code');
        $locByCode = Location::pluck('id', 'code');

        $errors = [];
        $validRows = [];

        foreach ($request->input('rows') as $index => $row) {
            $validator = Validator::make($row, [
                'employee_code' => ['required', 'string', 'max:30'],
                'first_name' => ['required', 'string', 'max:100'],
                'last_name' => ['required', 'string', 'max:100'],
                'email' => ['required', 'email', 'max:191'],
                'job_title' => ['required', 'string', 'max:150'],
                'hire_date' => ['required', 'date'],
                'employment_type' => ['nullable', 'in:full_time,part_time,contract,intern'],
                'employment_status' => ['nullable', 'in:active,probation,on_leave,terminated'],
            ]);

            if ($validator->fails()) {
                $errors[] = [
                    'row' => $index + 1,
                    'employee_code' => $row['employee_code'] ?? null,
                    'errors' => $validator->errors()->all(),
                ];

                continue;
            }

            $validRows[] = [
                'employee_code' => $row['employee_code'],
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'khmer_name' => $row['khmer_name'] ?? null,
                'email' => $row['email'],
                'phone' => $row['phone'] ?? null,
                'job_title' => $row['job_title'],
                'grade' => $row['grade'] ?? null,
                'employment_type' => $row['employment_type'] ?? 'full_time',
                'employment_status' => $row['employment_status'] ?? 'active',
                'hire_date' => $row['hire_date'],
                'department_id' => isset($row['department_code']) ? ($deptByCode[$row['department_code']] ?? null) : null,
                'location_id' => isset($row['location_code']) ? ($locByCode[$row['location_code']] ?? null) : null,
            ];
        }

        if ($dryRun || count($errors) > 0) {
            return response()->json([
                'dry_run' => $dryRun,
                'valid_count' => count($validRows),
                'error_count' => count($errors),
                'errors' => $errors,
            ], count($errors) > 0 && ! $dryRun ? 422 : 200);
        }

        $imported = 0;
        DB::transaction(function () use ($validRows, &$imported) {
            foreach ($validRows as $data) {
                Employee::updateOrCreate(
                    ['employee_code' => $data['employee_code']],
                    $data
                );
                $imported++;
            }
        });

        AuditLogService::record('imported', 'Employee', null, ['imported_count' => $imported]);

        return response()->json([
            'message' => __('messages.import.completed'),
            'imported_count' => $imported,
        ]);
    }

    public function exportCsv(): Response
    {
        $employees = Employee::with(['department:id,code,name', 'location:id,code,name'])->orderBy('employee_code')->get();
        $headers = ['employee_code', 'first_name', 'last_name', 'khmer_name', 'email', 'phone', 'job_title', 'grade', 'employment_type', 'employment_status', 'hire_date', 'department_code', 'location_code'];

        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $headers);

        foreach ($employees as $emp) {
            fputcsv($stream, [
                $emp->employee_code,
                $emp->first_name,
                $emp->last_name,
                $emp->khmer_name,
                $emp->email,
                $emp->phone,
                $emp->job_title,
                $emp->grade,
                $emp->employment_type,
                $emp->employment_status,
                $emp->hire_date?->format('Y-m-d'),
                $emp->department?->code,
                $emp->location?->code,
            ]);
        }

        rewind($stream);
        $csv = stream_get_contents($stream);
        fclose($stream);

        AuditLogService::record('exported', 'Employee', null, ['exported_count' => $employees->count()]);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="employees_export.csv"',
        ]);
    }

    public function dependents(Request $request, Employee $employee): JsonResponse
    {
        $user = $request->user();
        $isOwner = $user->employee && $user->employee->id === $employee->id;
        if (! $isOwner && ! $user->hasPermission('employees.view')) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        return response()->json(['data' => $employee->dependents()->orderBy('id')->get()]);
    }

    public function storeDependent(Request $request, Employee $employee): JsonResponse
    {
        $user = $request->user();
        $isOwner = $user->employee && $user->employee->id === $employee->id;
        if (! $isOwner && ! $user->hasPermission('employees.manage')) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'relationship' => ['required', 'in:spouse,child,parent,other'],
            'date_of_birth' => ['nullable', 'date'],
            'national_id' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:40'],
            'is_tax_dependent' => ['sometimes', 'boolean'],
            'is_insurance_beneficiary' => ['sometimes', 'boolean'],
        ]);

        $dep = $employee->dependents()->create($validated);
        AuditLogService::record('created', $dep, null, $dep->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $dep], 201);
    }

    public function destroyDependent(Request $request, Employee $employee, EmployeeDependent $dependent): JsonResponse
    {
        $user = $request->user();
        $isOwner = $user->employee && $user->employee->id === $employee->id;
        if ((! $isOwner && ! $user->hasPermission('employees.manage')) || $dependent->employee_id !== $employee->id) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        $dependent->delete();
        AuditLogService::record('deleted', $dependent, $dependent->toArray(), null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    private function syncCustomFields(Employee $employee, array $customFields): void
    {
        if (empty($customFields)) {
            return;
        }

        $definitions = CustomFieldDefinition::whereIn('field_key', array_keys($customFields))->get()->keyBy('field_key');

        foreach ($customFields as $key => $value) {
            if (! isset($definitions[$key])) {
                continue;
            }
            CustomFieldValue::updateOrCreate(
                [
                    'custom_field_definition_id' => $definitions[$key]->id,
                    'employee_id' => $employee->id,
                ],
                ['value' => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value]
            );
        }
    }
}
