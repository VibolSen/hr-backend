<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SecurityPolicy;
use App\Models\SsoProvider;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class RbacController extends Controller
{
    public function roles(): JsonResponse
    {
        $roles = Role::with('permissions:id,slug,module,action')
            ->withCount('users')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $roles]);
    }

    public function storeRole(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:roles,name'],
            'description' => ['nullable', 'string', 'max:255'],
            'permission_ids' => ['nullable', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $role = Role::create([
            'name' => $validated['name'],
            'slug' => Str::slug($validated['name'], '_'),
            'description' => $validated['description'] ?? null,
            'is_system' => false,
        ]);

        if (! empty($validated['permission_ids'])) {
            $role->permissions()->sync($validated['permission_ids']);
        }

        AuditLogService::record('created', $role, null, $role->toArray());

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $role->load('permissions'),
        ], 201);
    }

    public function updateRole(Request $request, Role $role): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100', 'unique:roles,name,'.$role->id],
            'description' => ['nullable', 'string', 'max:255'],
            'permission_ids' => ['sometimes', 'array'],
            'permission_ids.*' => ['integer', 'exists:permissions,id'],
        ]);

        $old = ['name' => $role->name, 'permissions' => $role->permissions()->pluck('permissions.id')->all()];
        $role->update(collect($validated)->only(['name', 'description'])->all());

        if (array_key_exists('permission_ids', $validated)) {
            $role->permissions()->sync($validated['permission_ids']);
        }

        AuditLogService::record('updated', $role, $old, [
            'name' => $role->name,
            'permissions' => $role->permissions()->pluck('permissions.id')->all(),
        ]);

        return response()->json([
            'message' => __('messages.crud.updated'),
            'data' => $role->load('permissions'),
        ]);
    }

    public function destroyRole(Role $role): JsonResponse
    {
        if ($role->is_system) {
            return response()->json(['message' => __('messages.rbac.system_role_protected')], 422);
        }

        $old = $role->toArray();
        $role->delete();
        AuditLogService::record('deleted', 'Role', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function permissions(): JsonResponse
    {
        $permissions = Permission::orderBy('module')->orderBy('action')->get();

        return response()->json([
            'data' => $permissions,
            'grouped' => $permissions->groupBy('module'),
        ]);
    }

    public function users(Request $request): JsonResponse
    {
        $query = User::with(['roles', 'employee:id,user_id,employee_code,first_name,last_name,job_title,department_id'])
            ->withCount('tokens');

        if ($search = $request->string('search')->trim()->toString()) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }
        if ($status = $request->string('status')->toString()) {
            $query->where('status', $status);
        }

        $unlinkedEmployees = Employee::whereNull('user_id')
            ->orderBy('employee_code')
            ->get(['id', 'employee_code', 'first_name', 'last_name', 'job_title']);

        return response()->json([
            'data' => $query->orderBy('name')->get(),
            'unlinked_employees' => $unlinkedEmployees,
        ]);
    }

    public function storeUser(Request $request): JsonResponse
    {
        $policy = SecurityPolicy::current();
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', 'string', $policy->passwordRule()],
            'locale' => ['nullable', 'in:en,km'],
            'status' => ['nullable', 'in:active,inactive'],
            'role_id' => ['nullable', 'integer', 'exists:roles,id'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'locale' => $validated['locale'] ?? 'en',
            'timezone' => 'Asia/Phnom_Penh',
            'currency' => 'USD',
            'status' => $validated['status'] ?? 'active',
        ]);

        $roleId = $validated['role_id'] ?? Role::where('slug', 'employee')->value('id');
        if ($roleId) {
            $user->roles()->attach($roleId);
        }

        if (! empty($validated['employee_id'])) {
            Employee::where('id', $validated['employee_id'])
                ->whereNull('user_id')
                ->update(['user_id' => $user->id]);
        }

        AuditLogService::record('created', $user, null, $user->only(['name', 'email', 'status', 'locale']));

        return response()->json([
            'message' => __('messages.crud.created'),
            'data' => $user->load(['roles', 'employee:id,user_id,employee_code,job_title,department_id']),
        ], 201);
    }

    public function updateUser(Request $request, User $user): JsonResponse
    {
        $policy = SecurityPolicy::current();
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'email' => ['sometimes', 'required', 'email', 'max:191', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', $policy->passwordRule()],
            'locale' => ['sometimes', 'in:en,km'],
            'status' => ['sometimes', 'in:active,inactive'],
            'role_id' => ['nullable', 'integer', 'exists:roles,id'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
        ]);

        if (($validated['status'] ?? null) === 'inactive' && $user->id === $request->user()->id) {
            return response()->json(['message' => __('messages.rbac.cannot_deactivate_self')], 422);
        }

        $old = $user->only(['name', 'email', 'status', 'locale']);
        $updates = collect($validated)->only(['name', 'email', 'locale', 'status'])->all();
        if (! empty($validated['password'])) {
            $updates['password'] = $validated['password'];
        }

        $user->update($updates);

        if (isset($validated['role_id'])) {
            $user->roles()->sync([$validated['role_id']]);
        }

        if (array_key_exists('employee_id', $validated)) {
            Employee::where('user_id', $user->id)->update(['user_id' => null]);
            if (! empty($validated['employee_id'])) {
                Employee::where('id', $validated['employee_id'])
                    ->whereNull('user_id')
                    ->update(['user_id' => $user->id]);
            }
        }

        if ($user->status === 'inactive') {
            $user->tokens()->delete();
        }

        AuditLogService::record('updated', $user, $old, $user->only(['name', 'email', 'status', 'locale']));

        return response()->json([
            'message' => __('messages.crud.updated'),
            'data' => $user->fresh(['roles', 'employee:id,user_id,employee_code,first_name,last_name,job_title,department_id']),
        ]);
    }

    public function resetUserPassword(Request $request, User $user): JsonResponse
    {
        $policy = SecurityPolicy::current();
        $validated = $request->validate([
            'password' => ['required', 'string', $policy->passwordRule()],
            'revoke_sessions' => ['sometimes', 'boolean'],
            'must_change_password' => ['sometimes', 'boolean'],
        ]);

        $user->update([
            'password' => $validated['password'],
            'must_change_password' => $validated['must_change_password'] ?? true,
        ]);

        $revoked = 0;
        if ($validated['revoke_sessions'] ?? true) {
            $revoked = $user->tokens()->delete();
        }

        AuditLogService::record('admin_password_reset', $user, null, [
            'revoked_sessions' => $revoked,
            'must_change_password' => (bool) $user->must_change_password,
        ]);

        return response()->json([
            'message' => __('messages.profile.password_changed'),
            'revoked_sessions' => $revoked,
        ]);
    }

    public function resetUserMfa(User $user): JsonResponse
    {
        $user->forceFill([
            'mfa_enabled' => false,
            'mfa_secret' => null,
            'mfa_recovery_codes' => null,
        ])->save();

        AuditLogService::record('admin_mfa_reset', $user, null, ['mfa_enabled' => false]);

        return response()->json([
            'message' => __('messages.auth.mfa_disabled'),
        ]);
    }

    public function revokeUserSessions(Request $request, User $user): JsonResponse
    {
        $query = $user->tokens();
        if ($user->id === $request->user()->id && $request->user()->currentAccessToken()) {
            $query->where('id', '!=', $request->user()->currentAccessToken()->id);
        }
        $revoked = $query->delete();

        AuditLogService::record('admin_sessions_revoked', $user, null, ['revoked_count' => $revoked]);

        return response()->json([
            'message' => __('messages.profile.session_revoked'),
            'revoked_count' => $revoked,
        ]);
    }

    public function destroyUser(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            return response()->json(['message' => __('messages.rbac.cannot_delete_self')], 422);
        }

        $old = $user->only(['id', 'name', 'email', 'status']);
        Employee::where('user_id', $user->id)->update(['user_id' => null]);
        $user->tokens()->delete();
        $user->delete();

        AuditLogService::record('deleted', 'User', $old, null);

        return response()->json(['message' => __('messages.crud.deleted')]);
    }

    public function assignUserRoles(Request $request, User $user): JsonResponse
    {
        $validated = $request->validate([
            'assignments' => ['required', 'array'],
            'assignments.*.role_id' => ['required', 'integer', 'exists:roles,id'],
            'assignments.*.department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'assignments.*.location_id' => ['nullable', 'integer', 'exists:locations,id'],
        ]);

        $old = $user->roles()->pluck('roles.id')->all();
        $user->roles()->detach();

        foreach ($validated['assignments'] as $assignment) {
            $user->roles()->attach($assignment['role_id'], [
                'department_id' => $assignment['department_id'] ?? null,
                'location_id' => $assignment['location_id'] ?? null,
            ]);
        }

        AuditLogService::record('updated', $user, ['roles' => $old], ['assignments' => $validated['assignments']]);

        return response()->json([
            'message' => __('messages.crud.updated'),
            'data' => $user->load('roles'),
        ]);
    }

    public function listSsoProviders(): JsonResponse
    {
        return response()->json(['data' => SsoProvider::orderBy('id')->get()]);
    }

    public function upsertSsoProvider(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'id' => ['nullable', 'integer', 'exists:sso_providers,id'],
            'name' => ['required', 'string', 'max:100'],
            'driver' => ['required', 'in:saml,oidc,google,microsoft'],
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string'],
            'discovery_url' => ['nullable', 'url', 'max:500'],
            'redirect_uri' => ['nullable', 'url', 'max:500'],
            'enabled' => ['boolean'],
        ]);

        $provider = isset($validated['id'])
            ? SsoProvider::findOrFail($validated['id'])
            : new SsoProvider;

        $provider->fill($validated);
        $provider->save();

        AuditLogService::record('updated', $provider, null, $provider->only(['name', 'driver', 'enabled']));

        return response()->json([
            'message' => __('messages.crud.updated'),
            'data' => $provider,
        ]);
    }
}
