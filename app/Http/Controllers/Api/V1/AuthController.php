<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\EmployeeContact;
use App\Models\Role;
use App\Models\SecurityPolicy;
use App\Models\SsoProvider;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\TotpService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuthController extends Controller
{
    public function __construct(private readonly TotpService $totp) {}

    public function register(Request $request): JsonResponse
    {
        $policy = SecurityPolicy::current();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', 'string', $policy->passwordRule(), 'confirmed'],
            'locale' => ['nullable', 'in:en,km'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'currency' => ['nullable', 'string', 'max:10'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'password_changed_at' => now(),
            'locale' => $validated['locale'] ?? 'en',
            'timezone' => $validated['timezone'] ?? 'Asia/Phnom_Penh',
            'currency' => $validated['currency'] ?? 'USD',
            'status' => 'active',
        ]);

        $employeeRole = Role::where('slug', 'employee')->first();
        if ($employeeRole) {
            $user->roles()->attach($employeeRole->id);
        }

        $expiresAt = $policy->session_lifetime_minutes > 0 ? now()->addMinutes($policy->session_lifetime_minutes) : null;
        $token = $user->createToken('hrm-web', ['*'], $expiresAt)->plainTextToken;
        AuditLogService::record('registered', $user, null, ['email' => $user->email], $user->id);

        return response()->json([
            'message' => __('messages.auth.register_success'),
            'token' => $token,
            'user' => $this->formatUser($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $policy = SecurityPolicy::current();
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'mfa_code' => ['nullable', 'string', 'max:16'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if ($user && $user->locked_until && now()->lt($user->locked_until)) {
            return response()->json([
                'message' => __('messages.auth.account_locked'),
                'locked_until' => $user->locked_until->toIso8601String(),
            ], 423);
        }

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            if ($user) {
                $attempts = ($user->failed_login_attempts ?? 0) + 1;
                $lockUntil = ($policy->max_login_attempts > 0 && $attempts >= $policy->max_login_attempts)
                    ? now()->addMinutes(max(1, (int) $policy->lockout_minutes))
                    : null;
                $user->forceFill([
                    'failed_login_attempts' => $lockUntil ? 0 : $attempts,
                    'locked_until' => $lockUntil,
                ])->save();
                if ($lockUntil) {
                    AuditLogService::record('account_locked', $user, null, ['locked_until' => $lockUntil->toIso8601String()], $user->id);
                }
            }

            return response()->json(['message' => __('messages.auth.invalid_credentials')], 401);
        }

        if ($user->status !== 'active') {
            return response()->json(['message' => __('messages.auth.account_inactive')], 403);
        }

        if ($user->mfa_enabled && $user->mfa_secret) {
            $code = $validated['mfa_code'] ?? null;
            if (! $code) {
                return response()->json([
                    'message' => __('messages.auth.mfa_required'),
                    'mfa_required' => true,
                ], 202);
            }

            $recoveryCodes = $user->mfa_recovery_codes ?? [];
            $validTotp = $this->totp->verifyCode($user->mfa_secret, $code);
            $validRecovery = in_array($code, $recoveryCodes, true);

            if (! $validTotp && ! $validRecovery) {
                $attempts = (int) $user->failed_login_attempts + 1;
                $lockUntil = ($policy->max_login_attempts > 0 && $attempts >= $policy->max_login_attempts)
                    ? now()->addMinutes(max(1, (int) $policy->lockout_minutes))
                    : null;

                $user->forceFill([
                    'failed_login_attempts' => $attempts,
                    'locked_until' => $lockUntil,
                ])->save();

                if ($lockUntil) {
                    AuditLogService::record('account_locked', $user, null, ['locked_until' => $lockUntil->toIso8601String(), 'reason' => 'mfa_failed'], $user->id);

                    return response()->json([
                        'message' => __('messages.auth.account_locked', ['minutes' => $policy->lockout_minutes]),
                    ], 423);
                }

                return response()->json(['message' => __('messages.auth.mfa_invalid')], 422);
            }

            if ($validRecovery) {
                $user->mfa_recovery_codes = array_values(array_diff($recoveryCodes, [$code]));
                $user->save();
            }
        }

        $user->forceFill([
            'last_login_at' => now(),
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        $expiresAt = $policy->session_lifetime_minutes > 0 ? now()->addMinutes($policy->session_lifetime_minutes) : null;
        $token = $user->createToken('hrm-web', ['*'], $expiresAt)->plainTextToken;

        AuditLogService::record('login', $user, null, ['email' => $user->email], $user->id);

        return response()->json([
            'message' => __('messages.auth.login_success'),
            'token' => $token,
            'user' => $this->formatUser($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->formatUser($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => __('messages.auth.logout_success')]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::where('email', $validated['email'])->first();
        $plainToken = null;

        if ($user) {
            $plainToken = Str::random(48);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                [
                    'token' => Hash::make($plainToken),
                    'created_at' => now(),
                ]
            );
            AuditLogService::record('password_reset_requested', $user, null, ['email' => $user->email], $user->id);
        }

        $payload = ['message' => __('messages.auth.reset_link_sent')];
        if ($plainToken && ! app()->isProduction()) {
            $payload['reset_token'] = $plainToken;
        }

        return response()->json($payload);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $policy = SecurityPolicy::current();
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', $policy->passwordRule(), 'confirmed'],
        ]);

        $record = DB::table('password_reset_tokens')->where('email', $validated['email'])->first();
        if (! $record || ! Hash::check($validated['token'], $record->token)) {
            return response()->json(['message' => __('messages.auth.reset_token_invalid')], 422);
        }

        if ($record->created_at && Carbon::parse($record->created_at)->diffInMinutes(now()) > 60) {
            DB::table('password_reset_tokens')->where('email', $validated['email'])->delete();

            return response()->json(['message' => __('messages.auth.reset_token_invalid')], 422);
        }

        $user = User::where('email', $validated['email'])->first();
        if (! $user) {
            return response()->json(['message' => __('messages.auth.reset_token_invalid')], 422);
        }

        $user->update([
            'password' => $validated['password'],
            'must_change_password' => false,
            'password_changed_at' => now(),
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ]);
        $user->tokens()->delete();
        DB::table('password_reset_tokens')->where('email', $validated['email'])->delete();

        AuditLogService::record('password_reset_completed', $user, null, ['email' => $user->email], $user->id);

        return response()->json(['message' => __('messages.auth.password_reset_success')]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'locale' => ['sometimes', 'in:en,km'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'currency' => ['sometimes', 'string', 'max:10'],
        ]);

        $user = $request->user();
        $old = $user->only(['locale', 'timezone', 'currency']);
        $user->update($validated);

        if (isset($validated['locale'])) {
            app()->setLocale($validated['locale']);
        }

        AuditLogService::record('updated', $user, $old, $user->only(['locale', 'timezone', 'currency']), $user->id);

        return response()->json([
            'message' => __('messages.locale.updated'),
            'user' => $this->formatUser($user),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user->id)],
            'locale' => ['sometimes', 'in:en,km'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'currency' => ['sometimes', 'string', 'max:10'],
            'first_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'last_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'khmer_name' => ['sometimes', 'nullable', 'string', 'max:150'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'date_of_birth' => ['sometimes', 'nullable', 'date'],
            'gender' => ['sometimes', 'nullable', 'in:male,female,other'],
            'nationality' => ['sometimes', 'nullable', 'string', 'max:80'],
        ]);

        $old = $user->only(['name', 'email', 'locale', 'timezone', 'currency']);
        $userFields = collect($validated)->only(['name', 'email', 'locale', 'timezone', 'currency'])->all();

        if (! empty($userFields)) {
            $user->update($userFields);
        }

        if (isset($validated['locale'])) {
            app()->setLocale($validated['locale']);
        }

        if ($user->employee) {
            $empFields = collect($validated)
                ->only(['first_name', 'last_name', 'khmer_name', 'phone', 'address', 'date_of_birth', 'gender', 'nationality'])
                ->all();
            if (isset($validated['email'])) {
                $empFields['email'] = $validated['email'];
            }
            if (! empty($empFields)) {
                $user->employee->update($empFields);
            }
        }

        $user->refresh();
        AuditLogService::record('profile_updated', $user, $old, $user->only(['name', 'email', 'locale', 'timezone', 'currency']), $user->id);

        return response()->json([
            'message' => __('messages.profile.updated'),
            'user' => $this->formatUser($user),
        ]);
    }

    public function uploadAvatar(Request $request): JsonResponse
    {
        $request->validate([
            'avatar' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        $user = $request->user();
        $disk = config('filesystems.default', 'minio');
        $file = $request->file('avatar');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
        $filename = 'avatar_'.Str::random(12).'.'.$ext;
        $path = "avatars/{$user->id}/{$filename}";

        if ($user->avatar_path) {
            try {
                Storage::disk($disk)->delete($user->avatar_path);
            } catch (\Throwable) {
                // ignore missing previous object
            }
        }

        Storage::disk($disk)->putFileAs("avatars/{$user->id}", $file, $filename);

        $user->forceFill(['avatar_path' => $path])->save();
        if ($user->employee) {
            $user->employee->forceFill(['avatar_path' => $path])->save();
        }

        AuditLogService::record('avatar_uploaded', $user, null, ['avatar_path' => $path], $user->id);

        return response()->json([
            'message' => __('messages.profile.avatar_uploaded'),
            'user' => $this->formatUser($user->fresh()),
        ]);
    }

    public function deleteAvatar(Request $request): JsonResponse
    {
        $user = $request->user();
        $disk = config('filesystems.default', 'minio');

        if ($user->avatar_path) {
            try {
                Storage::disk($disk)->delete($user->avatar_path);
            } catch (\Throwable) {
                // ignore
            }
        }

        $user->forceFill(['avatar_path' => null])->save();
        if ($user->employee) {
            $user->employee->forceFill(['avatar_path' => null])->save();
        }

        AuditLogService::record('avatar_removed', $user, null, ['avatar_path' => null], $user->id);

        return response()->json([
            'message' => __('messages.profile.avatar_removed'),
            'user' => $this->formatUser($user->fresh()),
        ]);
    }

    public function showAvatar(User $user): StreamedResponse|JsonResponse
    {
        if (! $user->avatar_path || ! str_starts_with($user->avatar_path, 'avatars/')) {
            return response()->json(['message' => __('messages.crud.not_found')], 404);
        }

        $disk = config('filesystems.default', 'minio');
        if (! Storage::disk($disk)->exists($user->avatar_path)) {
            return response()->json(['message' => __('messages.crud.not_found')], 404);
        }

        $ext = strtolower(pathinfo($user->avatar_path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => 'image/png',
        };

        return Storage::disk($disk)->response($user->avatar_path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $policy = SecurityPolicy::current();
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', $policy->passwordRule(), 'confirmed'],
        ]);

        $user = $request->user();
        if (! Hash::check($validated['current_password'], $user->password)) {
            return response()->json(['message' => __('messages.profile.current_password_invalid')], 422);
        }

        $user->update([
            'password' => $validated['password'],
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        AuditLogService::record('password_changed', $user, null, ['changed_at' => now()->toIso8601String()], $user->id);

        return response()->json(['message' => __('messages.profile.password_changed')]);
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentId = $user->currentAccessToken()?->id;

        $sessions = $user->tokens()
            ->orderByDesc('last_used_at')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($token) => [
                'id' => $token->id,
                'name' => $token->name,
                'is_current' => $token->id === $currentId,
                'last_used_at' => $token->last_used_at?->toIso8601String(),
                'created_at' => $token->created_at?->toIso8601String(),
            ]);

        return response()->json(['data' => $sessions]);
    }

    public function revokeSession(Request $request, int $tokenId): JsonResponse
    {
        $user = $request->user();
        $deleted = $user->tokens()->where('id', $tokenId)->delete();

        if (! $deleted) {
            return response()->json(['message' => __('messages.crud.not_found')], 404);
        }

        AuditLogService::record('session_revoked', $user, null, ['token_id' => $tokenId], $user->id);

        return response()->json(['message' => __('messages.profile.session_revoked')]);
    }

    public function storeProfileContact(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        if (! $employee) {
            return response()->json(['message' => __('messages.employee.not_linked')], 422);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'relationship' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:191'],
            'address' => ['nullable', 'string', 'max:300'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['is_primary'])) {
            $employee->contacts()->update(['is_primary' => false]);
        }

        $contact = $employee->contacts()->create($validated);

        return response()->json([
            'message' => __('messages.profile.contact_added'),
            'data' => $contact,
            'user' => $this->formatUser($request->user()->fresh()),
        ], 201);
    }

    public function destroyProfileContact(Request $request, EmployeeContact $contact): JsonResponse
    {
        $employee = $request->user()->employee;
        if (! $employee || $contact->employee_id !== $employee->id) {
            return response()->json(['message' => __('messages.auth.unauthorized')], 403);
        }

        $contact->delete();

        return response()->json([
            'message' => __('messages.profile.contact_deleted'),
            'user' => $this->formatUser($request->user()->fresh()),
        ]);
    }

    public function setupMfa(Request $request): JsonResponse
    {
        $user = $request->user();
        $secret = $this->totp->generateSecret();
        $user->forceFill(['mfa_secret' => $secret])->save();

        return response()->json([
            'secret' => $secret,
            'otpauth_uri' => $this->totp->getProvisioningUri($secret, $user->email),
        ]);
    }

    public function enableMfa(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ]);

        $user = $request->user();
        if (! $user->mfa_secret || ! $this->totp->verifyCode($user->mfa_secret, $validated['code'])) {
            return response()->json(['message' => __('messages.auth.mfa_invalid')], 422);
        }

        $recoveryCodes = collect(range(1, 8))
            ->map(fn () => strtoupper(Str::random(4).'-'.Str::random(4)))
            ->all();

        $user->forceFill([
            'mfa_enabled' => true,
            'mfa_recovery_codes' => $recoveryCodes,
        ])->save();

        AuditLogService::record('mfa_enabled', $user, null, ['mfa_enabled' => true], $user->id);

        return response()->json([
            'message' => __('messages.auth.mfa_enabled'),
            'recovery_codes' => $recoveryCodes,
        ]);
    }

    public function disableMfa(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string'],
        ]);

        $user = $request->user()->loadMissing('roles');
        if (SecurityPolicy::current()->requiresMfaFor($user)) {
            return response()->json(['message' => __('messages.auth.mfa_required')], 403);
        }

        if (! Hash::check($validated['password'], $user->password)) {
            return response()->json(['message' => __('messages.auth.invalid_credentials')], 422);
        }

        $user->forceFill([
            'mfa_enabled' => false,
            'mfa_secret' => null,
            'mfa_recovery_codes' => null,
        ])->save();

        AuditLogService::record('mfa_disabled', $user, null, ['mfa_enabled' => false], $user->id);

        return response()->json(['message' => __('messages.auth.mfa_disabled')]);
    }

    public function ssoProviders(): JsonResponse
    {
        return response()->json([
            'providers' => SsoProvider::where('enabled', true)
                ->get(['id', 'name', 'driver', 'discovery_url', 'redirect_uri']),
        ]);
    }

    public function ssoAuthorize(string $driver): JsonResponse
    {
        $provider = SsoProvider::where('driver', $driver)->where('enabled', true)->first();
        if (! $provider) {
            return response()->json(['message' => __('messages.auth.sso_not_configured')], 404);
        }

        $state = Str::random(32);

        return response()->json([
            'provider' => $provider->name,
            'driver' => $provider->driver,
            'state' => $state,
            'authorization_url' => ($provider->discovery_url ?: 'https://sso.example.com/authorize')
                .'?client_id='.urlencode((string) $provider->client_id)
                .'&redirect_uri='.urlencode((string) $provider->redirect_uri)
                .'&response_type=code&scope=openid%20profile%20email&state='.$state,
        ]);
    }

    private function formatUser(User $user): array
    {
        $user->loadMissing(['roles', 'employee.department', 'employee.location', 'employee.contacts']);
        $policy = SecurityPolicy::current();

        $mfaSetupRequired = ! $user->mfa_enabled && $policy->requiresMfaFor($user);
        $lastPwdAt = $user->password_changed_at ?? $user->created_at;
        $passwordExpired = $policy->password_expiry_days > 0
            && $lastPwdAt
            && Carbon::parse($lastPwdAt)->diffInDays(now()) >= $policy->password_expiry_days;

        $avatarUrl = $user->avatar_path
            ? url('/api/v1/auth/avatar/'.$user->id.'?v='.md5($user->avatar_path))
            : null;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'locale' => $user->locale,
            'timezone' => $user->timezone,
            'currency' => $user->currency,
            'status' => $user->status,
            'mfa_enabled' => $user->mfa_enabled,
            'mfa_setup_required' => $mfaSetupRequired,
            'must_change_password' => (bool) $user->must_change_password,
            'password_expired' => $passwordExpired,
            'avatar_path' => $user->avatar_path,
            'avatar_url' => $avatarUrl,
            'last_login_at' => $user->last_login_at,
            'roles' => $user->roles->map(fn ($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'slug' => $r->slug,
                'department_id' => $r->pivot->department_id ?? null,
                'location_id' => $r->pivot->location_id ?? null,
            ])->values(),
            'permissions' => $user->permissionSlugs(),
            'employee' => $user->employee ? [
                'id' => $user->employee->id,
                'employee_code' => $user->employee->employee_code,
                'first_name' => $user->employee->first_name,
                'last_name' => $user->employee->last_name,
                'full_name' => $user->employee->full_name,
                'khmer_name' => $user->employee->khmer_name,
                'phone' => $user->employee->phone,
                'address' => $user->employee->address,
                'date_of_birth' => $user->employee->date_of_birth?->format('Y-m-d'),
                'gender' => $user->employee->gender,
                'nationality' => $user->employee->nationality,
                'job_title' => $user->employee->job_title,
                'department' => $user->employee->department?->only(['id', 'name', 'code']),
                'location' => $user->employee->location?->only(['id', 'name', 'code']),
                'contacts' => $user->employee->contacts->map(fn ($c) => [
                    'id' => $c->id,
                    'name' => $c->name,
                    'relationship' => $c->relationship,
                    'phone' => $c->phone,
                    'email' => $c->email,
                    'address' => $c->address,
                    'is_primary' => $c->is_primary,
                ])->values(),
            ] : null,
        ];
    }
}
