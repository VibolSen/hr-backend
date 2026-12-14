<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SsoProvider;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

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

    public function users(): JsonResponse
    {
        $users = User::with(['roles', 'employee:id,user_id,employee_code,job_title,department_id'])
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $users]);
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
