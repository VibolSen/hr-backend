<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DocumentTemplate;
use App\Models\DocumentVersion;
use App\Models\HrDocument;
use App\Models\SignatureRequest;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentController extends Controller
{
    public function templates(): JsonResponse
    {
        return response()->json(['data' => DocumentTemplate::orderBy('code')->get()]);
    }

    public function storeTemplate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:document_templates,code'],
            'title_en' => ['required', 'string', 'max:180'],
            'title_km' => ['nullable', 'string', 'max:180'],
            'category' => ['required', 'in:contract,letter,certificate,policy'],
            'body_en' => ['required', 'string'],
            'body_km' => ['nullable', 'string'],
        ]);

        $tpl = DocumentTemplate::create($validated);
        AuditLogService::record('created', $tpl, null, $tpl->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $tpl], 201);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $isHr = $user->hasPermission('employees.manage');
        $isManager = $user->hasPermission('leave.approve');
        $empId = $user->employee?->id;

        $query = HrDocument::with(['employee:id,employee_code,first_name,last_name,khmer_name', 'versions', 'signatureRequests.employee:id,first_name,last_name']);

        if (! $isHr) {
            $query->where(function ($q) use ($isManager, $empId) {
                $q->where('access_level', 'company');
                if ($isManager) {
                    $q->orWhere('access_level', 'manager');
                }
                if ($empId) {
                    $q->orWhere(fn ($q2) => $q2->where('access_level', 'employee_private')->where('employee_id', $empId));
                }
            });
        }

        if ($category = $request->string('category')->toString()) {
            $query->where('category', $category);
        }
        if ($request->boolean('expiring_soon')) {
            $query->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', now()->addDays(60));
        }

        return response()->json(['data' => $query->orderByDesc('updated_at')->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title_en' => ['required', 'string', 'max:200'],
            'title_km' => ['nullable', 'string', 'max:200'],
            'category' => ['required', 'in:contract,letter,policy,compliance,certificate'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'access_level' => ['nullable', 'in:company,hr_only,manager,employee_private'],
            'expiry_date' => ['nullable', 'date'],
            'requires_signature' => ['boolean'],
            'file' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:10240'],
        ]);

        $path = null;
        if ($request->hasFile('file')) {
            $disk = config('filesystems.default', 'minio');
            $path = $request->file('file')->store('hr-documents', $disk);
        }

        $doc = HrDocument::create([
            'title_en' => $validated['title_en'],
            'title_km' => $validated['title_km'] ?? null,
            'category' => $validated['category'],
            'employee_id' => $validated['employee_id'] ?? null,
            'access_level' => $validated['access_level'] ?? 'company',
            'current_version' => 1,
            'file_path' => $path,
            'expiry_date' => $validated['expiry_date'] ?? null,
            'requires_signature' => $validated['requires_signature'] ?? false,
            'created_by' => $request->user()->id,
        ]);

        if ($path) {
            DocumentVersion::create([
                'hr_document_id' => $doc->id,
                'version_number' => 1,
                'file_path' => $path,
                'change_summary' => 'Initial upload',
                'uploaded_by' => $request->user()->id,
            ]);
        }

        if ($doc->requires_signature && $doc->employee_id) {
            SignatureRequest::create([
                'hr_document_id' => $doc->id,
                'employee_id' => $doc->employee_id,
                'status' => 'pending',
            ]);
        }

        AuditLogService::record('created', $doc, null, $doc->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $doc->load(['versions', 'signatureRequests'])], 201);
    }

    public function uploadVersion(Request $request, HrDocument $hrDocument): JsonResponse
    {
        $validated = $request->validate([
            'change_summary' => ['nullable', 'string', 'max:255'],
            'file' => ['required', 'file', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg', 'max:10240'],
        ]);

        $disk = config('filesystems.default', 'minio');
        $path = $request->file('file')->store('hr-documents', $disk);
        $nextVersion = $hrDocument->current_version + 1;

        $version = DocumentVersion::create([
            'hr_document_id' => $hrDocument->id,
            'version_number' => $nextVersion,
            'file_path' => $path,
            'change_summary' => $validated['change_summary'] ?? "Version {$nextVersion}",
            'uploaded_by' => $request->user()->id,
        ]);

        $hrDocument->update([
            'current_version' => $nextVersion,
            'file_path' => $path,
        ]);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $version], 201);
    }

    public function signatureRequests(Request $request): JsonResponse
    {
        $user = $request->user();
        $isHr = $user->hasPermission('employees.manage');
        $query = SignatureRequest::with(['document:id,title_en,title_km,category', 'employee:id,employee_code,first_name,last_name,khmer_name']);

        if (! $isHr || $request->boolean('mine')) {
            if (! $user->employee) {
                return response()->json(['data' => []]);
            }
            $query->where('employee_id', $user->employee->id);
        }

        return response()->json(['data' => $query->orderByDesc('created_at')->get()]);
    }

    public function sign(Request $request, SignatureRequest $signatureRequest): JsonResponse
    {
        $empId = $request->user()?->employee?->id;
        if (! $empId || $signatureRequest->employee_id !== $empId) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        if ($signatureRequest->status === 'signed') {
            return response()->json(['message' => __('messages.document.already_signed')], 422);
        }

        $validated = $request->validate([
            'signer_name' => ['required', 'string', 'max:150'],
            'signature_data' => ['required', 'string'],
        ]);

        $signatureRequest->update([
            'status' => 'signed',
            'signer_name' => $validated['signer_name'],
            'signature_data' => $validated['signature_data'],
            'ip_address' => $request->ip(),
            'signed_at' => now(),
        ]);

        AuditLogService::record('signed', $signatureRequest, null, ['signer_name' => $validated['signer_name']]);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $signatureRequest->fresh()]);
    }
}
