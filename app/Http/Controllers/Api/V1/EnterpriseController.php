<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CompanyAsset;
use App\Models\CompanySetting;
use App\Models\Employee;
use App\Models\HelpdeskTicket;
use App\Models\HrDocument;
use App\Models\NotificationChannel;
use App\Models\SecurityPolicy;
use App\Models\UserNotificationPreference;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EnterpriseController extends Controller
{
    // Task 38: Company Settings & Branding
    public function companySettings(): JsonResponse
    {
        $settings = CompanySetting::firstOrCreate([], [
            'name_en' => 'HRM System',
            'name_km' => 'ប្រព័ន្ធ HRM',
            'working_days_json' => ['mon', 'tue', 'wed', 'thu', 'fri'],
            'work_start_time' => '08:30',
            'work_end_time' => '17:30',
            'fiscal_year_start_month' => 1,
        ]);

        return response()->json([
            'data' => [
                ...$settings->toArray(),
                'logo_url' => $settings->logo_path
                    ? url('/api/v1/company/logo?v='.md5($settings->logo_path))
                    : null,
            ],
        ]);
    }

    public function updateCompanySettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name_en' => ['sometimes', 'required', 'string', 'max:180'],
            'name_km' => ['sometimes', 'nullable', 'string', 'max:180'],
            'tax_id' => ['sometimes', 'nullable', 'string', 'max:80'],
            'nssf_number' => ['sometimes', 'nullable', 'string', 'max:80'],
            'address' => ['sometimes', 'nullable', 'string', 'max:300'],
            'working_days_json' => ['sometimes', 'array'],
            'work_start_time' => ['sometimes', 'string', 'max:10'],
            'work_end_time' => ['sometimes', 'string', 'max:10'],
            'fiscal_year_start_month' => ['sometimes', 'integer', 'min:1', 'max:12'],
        ]);

        $settings = CompanySetting::firstOrCreate([], ['name_en' => 'HRM System']);
        $old = $settings->toArray();
        $settings->update($validated);
        AuditLogService::record('updated', $settings, $old, $settings->toArray());

        return $this->companySettings();
    }

    public function uploadCompanyLogo(Request $request): JsonResponse
    {
        $request->validate([
            'logo' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        $settings = CompanySetting::firstOrCreate([], ['name_en' => 'HRM System']);
        $disk = config('filesystems.default', 'minio');
        $file = $request->file('logo');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $filename = 'company_logo_'.Str::random(10).'.'.$ext;
        $path = "branding/{$filename}";

        if ($settings->logo_path) {
            try {
                Storage::disk($disk)->delete($settings->logo_path);
            } catch (\Throwable) {
                // ignore
            }
        }

        Storage::disk($disk)->putFileAs('branding', $file, $filename);
        $settings->forceFill(['logo_path' => $path])->save();
        AuditLogService::record('company_logo_uploaded', $settings, null, ['logo_path' => $path]);

        return $this->companySettings();
    }

    public function showCompanyLogo(): StreamedResponse|JsonResponse
    {
        $settings = CompanySetting::first();
        if (! $settings?->logo_path || ! str_starts_with($settings->logo_path, 'branding/')) {
            return response()->json(['message' => __('messages.crud.not_found')], 404);
        }

        $disk = config('filesystems.default', 'minio');
        if (! Storage::disk($disk)->exists($settings->logo_path)) {
            return response()->json(['message' => __('messages.crud.not_found')], 404);
        }

        return Storage::disk($disk)->response($settings->logo_path, null, [
            'Cache-Control' => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // Task 37: Notification Channels (Email, Telegram, Slack) & Per-User Alert Toggles
    public function notificationChannels(): JsonResponse
    {
        foreach (['email', 'telegram', 'slack'] as $ch) {
            NotificationChannel::firstOrCreate(['channel' => $ch], ['enabled' => $ch === 'email', 'config_json' => []]);
        }

        return response()->json(['data' => NotificationChannel::orderBy('id')->get()]);
    }

    public function updateNotificationChannel(Request $request, string $channel): JsonResponse
    {
        if (! in_array($channel, ['email', 'telegram', 'slack'], true)) {
            return response()->json(['message' => __('messages.crud.not_found')], 404);
        }

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'config_json' => ['nullable', 'array'],
        ]);

        $record = NotificationChannel::updateOrCreate(
            ['channel' => $channel],
            [
                'enabled' => $validated['enabled'],
                'config_json' => $validated['config_json'] ?? [],
            ]
        );

        AuditLogService::record('updated', $record, null, ['channel' => $channel, 'enabled' => $record->enabled]);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $record]);
    }

    public function userNotificationPreferences(Request $request): JsonResponse
    {
        $pref = UserNotificationPreference::firstOrCreate(
            ['user_id' => $request->user()->id],
            ['email_enabled' => true, 'telegram_enabled' => false, 'slack_enabled' => false, 'in_app_enabled' => true]
        );

        return response()->json(['data' => $pref]);
    }

    public function updateUserNotificationPreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email_enabled' => ['sometimes', 'boolean'],
            'telegram_enabled' => ['sometimes', 'boolean'],
            'slack_enabled' => ['sometimes', 'boolean'],
            'in_app_enabled' => ['sometimes', 'boolean'],
        ]);

        $pref = UserNotificationPreference::firstOrCreate(['user_id' => $request->user()->id]);
        $pref->update($validated);

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $pref->fresh()]);
    }

    // Task 40: Company Asset & Equipment Registry
    public function assets(Request $request): JsonResponse
    {
        $user = $request->user();
        $canManage = $user->hasPermission('employees.manage');
        $query = CompanyAsset::with('assignedEmployee:id,employee_code,first_name,last_name,khmer_name');

        if (! $canManage && $user->employee) {
            $query->where('assigned_employee_id', $user->employee->id);
        } elseif (! $canManage) {
            return response()->json(['data' => []]);
        }

        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        return response()->json(['data' => $query->orderBy('asset_tag')->get()]);
    }

    public function storeAsset(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'asset_tag' => ['required', 'string', 'max:60', 'unique:company_assets,asset_tag'],
            'name' => ['required', 'string', 'max:180'],
            'category' => ['required', 'in:laptop,monitor,phone,badge,accessory'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string'],
        ]);

        $asset = CompanyAsset::create([...$validated, 'status' => 'available']);
        AuditLogService::record('created', $asset, null, $asset->toArray());

        return response()->json(['message' => __('messages.crud.created'), 'data' => $asset], 201);
    }

    public function assignAsset(Request $request, CompanyAsset $companyAsset): JsonResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', 'exists:employees,id'],
        ]);

        $companyAsset->update([
            'assigned_employee_id' => $validated['employee_id'],
            'status' => 'assigned',
            'assigned_at' => now(),
            'returned_at' => null,
        ]);

        AuditLogService::record('assigned', $companyAsset, null, $companyAsset->toArray());

        return response()->json([
            'message' => __('messages.crud.updated'),
            'data' => $companyAsset->fresh('assignedEmployee:id,employee_code,first_name,last_name'),
        ]);
    }

    public function returnAsset(CompanyAsset $companyAsset): JsonResponse
    {
        $companyAsset->update([
            'assigned_employee_id' => null,
            'status' => 'available',
            'returned_at' => now(),
        ]);

        AuditLogService::record('returned', $companyAsset, null, $companyAsset->toArray());

        return response()->json(['message' => __('messages.crud.updated'), 'data' => $companyAsset->fresh()]);
    }

    public function destroyAsset(CompanyAsset $companyAsset): JsonResponse
    {
        $companyAsset->delete();

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    // Task 41: Unified RBAC-Scoped Global Quick Search (Ctrl+K)
    public function globalSearch(Request $request): JsonResponse
    {
        $q = trim($request->string('q')->toString());
        if (mb_strlen($q) < 2) {
            return response()->json(['employees' => [], 'documents' => [], 'tickets' => []]);
        }

        $user = $request->user();

        $employees = $user->hasPermission('employees.view')
            ? Employee::where(function ($query) use ($q) {
                $query->where('first_name', 'like', "%{$q}%")
                    ->orWhere('last_name', 'like', "%{$q}%")
                    ->orWhere('khmer_name', 'like', "%{$q}%")
                    ->orWhere('employee_code', 'like', "%{$q}%")
                    ->orWhere('email', 'like', "%{$q}%");
            })->limit(5)->get(['id', 'employee_code', 'first_name', 'last_name', 'khmer_name', 'job_title'])
            : collect();

        $documentsQuery = HrDocument::where(function ($query) use ($q) {
            $query->where('title_en', 'like', "%{$q}%")
                ->orWhere('title_km', 'like', "%{$q}%")
                ->orWhere('category', 'like', "%{$q}%");
        });
        if (! $user->hasPermission('employees.manage')) {
            $documentsQuery->where(function ($query) use ($user) {
                $query->where(function ($pub) {
                    $pub->whereNull('employee_id')
                        ->whereIn('access_level', ['public', 'all_employees', 'company']);
                });
                if ($user->employee) {
                    $query->orWhere('employee_id', $user->employee->id);
                }
            });
        }
        $documents = $documentsQuery->limit(5)->get(['id', 'title_en', 'title_km', 'category']);

        $ticketsQuery = HelpdeskTicket::where(function ($query) use ($q) {
            $query->where('subject', 'like', "%{$q}%")
                ->orWhere('ticket_number', 'like', "%{$q}%");
        });
        if (! $user->hasPermission('ess.manage') && $user->employee) {
            $ticketsQuery->where('employee_id', $user->employee->id);
        } elseif (! $user->hasPermission('ess.manage')) {
            $ticketsQuery->whereRaw('1 = 0');
        }
        $tickets = $ticketsQuery->limit(5)->get(['id', 'ticket_number', 'subject', 'status']);

        return response()->json([
            'employees' => $employees,
            'documents' => $documents,
            'tickets' => $tickets,
        ]);
    }

    // Dynamic Organization Security Policy
    public function securityPolicy(): JsonResponse
    {
        return response()->json(['data' => SecurityPolicy::current()]);
    }

    public function updateSecurityPolicy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'min_password_length' => ['sometimes', 'integer', 'min:6', 'max:32'],
            'require_uppercase' => ['sometimes', 'boolean'],
            'require_numbers' => ['sometimes', 'boolean'],
            'require_symbols' => ['sometimes', 'boolean'],
            'password_expiry_days' => ['sometimes', 'integer', 'min:0', 'max:365'],
            'mfa_enforcement' => ['sometimes', 'in:optional,admins_only,all_users'],
            'max_login_attempts' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'lockout_minutes' => ['sometimes', 'integer', 'min:1', 'max:1440'],
            'session_lifetime_minutes' => ['sometimes', 'integer', 'min:15', 'max:43200'],
        ]);

        $policy = SecurityPolicy::current();
        $old = $policy->toArray();
        $policy->update($validated);
        AuditLogService::record('security_policy_updated', $policy, $old, $policy->fresh()->toArray());

        return response()->json([
            'message' => __('messages.crud.updated'),
            'data' => $policy->fresh(),
        ]);
    }
}
