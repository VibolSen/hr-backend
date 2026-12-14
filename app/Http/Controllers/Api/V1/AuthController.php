<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\SsoProvider;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\TotpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private readonly TotpService $totp) {}

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'locale' => ['nullable', 'in:en,km'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'currency' => ['nullable', 'string', 'max:10'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'locale' => $validated['locale'] ?? 'en',
            'timezone' => $validated['timezone'] ?? 'Asia/Phnom_Penh',
            'currency' => $validated['currency'] ?? 'USD',
            'status' => 'active',
        ]);

        $employeeRole = Role::where('slug', 'employee')->first();
        if ($employeeRole) {
            $user->roles()->attach($employeeRole->id);
        }

        $token = $user->createToken('hrm-web')->plainTextToken;
        AuditLogService::record('registered', $user, null, ['email' => $user->email], $user->id);

        return response()->json([
            'message' => __('messages.auth.register_success'),
            'token' => $token,
            'user' => $this->formatUser($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'mfa_code' => ['nullable', 'string', 'max:16'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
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
                return response()->json(['message' => __('messages.auth.mfa_invalid')], 422);
            }

            if ($validRecovery) {
                $user->mfa_recovery_codes = array_values(array_diff($recoveryCodes, [$code]));
                $user->save();
            }
        }

        $user->forceFill(['last_login_at' => now()])->save();
        $token = $user->createToken('hrm-web')->plainTextToken;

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

        $user = $request->user();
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
        $user->loadMissing(['roles', 'employee.department', 'employee.location']);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'locale' => $user->locale,
            'timezone' => $user->timezone,
            'currency' => $user->currency,
            'status' => $user->status,
            'mfa_enabled' => $user->mfa_enabled,
            'avatar_path' => $user->avatar_path,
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
                'full_name' => $user->employee->full_name,
                'khmer_name' => $user->employee->khmer_name,
                'job_title' => $user->employee->job_title,
                'department' => $user->employee->department?->only(['id', 'name', 'code']),
                'location' => $user->employee->location?->only(['id', 'name', 'code']),
            ] : null,
        ];
    }
}
