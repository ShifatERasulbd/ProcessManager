<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RoleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();

        $roles = Role::query()
            ->with('permissions:id,name,slug,category')
            ->withCount('users')
            ->orderBy('id')
            ->get()
            ->map(fn (Role $role) => $this->present($role, $actor));

        return response()->json($roles);
    }

    /**
     * Minimal role list for the role picker on the user form.
     */
    public function options(Request $request): JsonResponse
    {
        $actor = $request->user();

        abort_unless(
            $actor->canAny(['read-roles', 'create-users', 'update-users']),
            403,
            'You are not allowed to view roles.'
        );

        $roles = Role::query()
            ->with('permissions:id,slug')
            ->orderBy('name')
            ->get()
            ->map(fn (Role $role) => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'assignable' => $actor->canAssignRole($role),
            ]);

        return response()->json($roles);
    }

    public function show(Request $request, Role $role): JsonResponse
    {
        $role->load(['permissions:id,name,slug,category', 'users:id,name,email'])->loadCount('users');

        $data = $this->present($role, $request->user());
        $data['users'] = $role->users->map->only(['id', 'name', 'email'])->values();

        return response()->json($data);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();

        $validated = $request->validate($this->rules());
        $name = trim($validated['name']);
        $slug = $this->uniqueSlug($name);
        $permissionIds = $this->normalizeIds($validated['permission_ids'] ?? []);
        $this->ensureCanGrant($actor, $permissionIds);
        $userIds = $this->memberIds($request, $actor);

        $role = DB::transaction(function () use ($name, $slug, $permissionIds, $userIds) {
            $role = Role::query()->create(['name' => $name, 'slug' => $slug]);
            $role->permissions()->sync($permissionIds);

            if ($userIds !== null) {
                $role->users()->sync($userIds);
            }

            return $role;
        });

        $this->logChanges($actor, $role, 'created', [
            'permissions' => ['attached' => $permissionIds, 'detached' => []],
            'users' => ['attached' => $userIds ?? [], 'detached' => []],
        ]);

        $role->load('permissions:id,name,slug,category')->loadCount('users');

        return response()->json($this->present($role, $actor), 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        $actor = $request->user();

        abort_unless(
            $actor->canAssignRole($role),
            403,
            'You cannot modify a role that has access you do not have.'
        );

        $userIds = $this->memberIds($request, $actor);

        if ($role->isProtected()) {
            // The Super Admin role keeps its name and permissions; only its members change.
            if ($userIds !== null && $userIds === []) {
                throw ValidationException::withMessages([
                    'user_ids' => 'At least one user must keep the '.$role->name.' role.',
                ]);
            }

            $changes = $userIds === null ? [] : ['users' => DB::transaction(fn () => $role->users()->sync($userIds))];
        } else {
            $validated = $request->validate($this->rules($role));
            $name = trim($validated['name']);
            $slug = $this->uniqueSlug($name, $role);
            $permissionIds = $this->normalizeIds($validated['permission_ids'] ?? []);
            $this->ensureCanGrant($actor, $permissionIds);

            $changes = DB::transaction(function () use ($role, $name, $slug, $permissionIds, $userIds) {
                $role->update(['name' => $name, 'slug' => $slug]);

                $changes = ['permissions' => $role->permissions()->sync($permissionIds)];

                if ($userIds !== null) {
                    $changes['users'] = $role->users()->sync($userIds);
                }

                return $changes;
            });
        }

        $this->logChanges($actor, $role, 'updated', $changes);

        $role->load(['permissions:id,name,slug,category', 'users:id,name,email'])->loadCount('users');
        $data = $this->present($role, $actor);
        $data['users'] = $role->users->map->only(['id', 'name', 'email'])->values();

        return response()->json($data);
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        $actor = $request->user();

        abort_if($role->isProtected(), 403, 'The '.$role->name.' role cannot be deleted.');
        abort_unless(
            $actor->canAssignRole($role),
            403,
            'You cannot delete a role that has access you do not have.'
        );

        DB::transaction(function () use ($role) {
            $role->users()->detach();
            $role->permissions()->detach();
            $role->delete();
        });

        return response()->json(['message' => 'Role deleted']);
    }

    private function rules(?Role $role = null): array
    {
        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('roles', 'name')->ignore($role?->id)->whereNull('deleted_at'),
            ],
            'permission_ids' => ['present', 'array'],
            'permission_ids.*' => ['integer', 'distinct', Rule::exists('permissions', 'id')],
        ];
    }

    /**
     * Roles are identified by slug in code, so two live roles must never share
     * one, and no new role may take the Super Admin slug.
     */
    private function uniqueSlug(string $name, ?Role $role = null): string
    {
        $slug = Str::slug($name);

        $taken = $slug === ''
            || ($slug === config('permissions.super_admin_role') && ! $role?->isSuperAdmin())
            || Role::query()->where('slug', $slug)->when($role, fn ($query) => $query->whereKeyNot($role->id))->exists();

        if ($taken) {
            throw ValidationException::withMessages([
                'name' => 'Choose a different name: this one is reserved or too close to an existing role.',
            ]);
        }

        return $slug;
    }

    /**
     * The member list to sync, or null when the request does not change members.
     */
    private function memberIds(Request $request, User $actor): ?array
    {
        if (! $request->has('user_ids')) {
            return null;
        }

        abort_unless($actor->can('update-users'), 403, 'You are not allowed to change who has a role.');

        $request->validate([
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer', 'distinct', Rule::exists('users', 'id')->whereNull('deleted_at')],
        ]);

        return $this->normalizeIds($request->input('user_ids') ?? []);
    }

    /**
     * Non-super-admins may only grant permissions they hold themselves.
     */
    private function ensureCanGrant(User $actor, array $permissionIds): void
    {
        if ($actor->isSuperAdmin() || $permissionIds === []) {
            return;
        }

        $notHeld = Permission::query()
            ->whereKey($permissionIds)
            ->whereNotIn('slug', $actor->permission_slugs)
            ->pluck('name');

        if ($notHeld->isNotEmpty()) {
            throw ValidationException::withMessages([
                'permission_ids' => 'You cannot grant permissions you do not have: '.$notHeld->implode(', ').'.',
            ]);
        }
    }

    private function normalizeIds(array $ids): array
    {
        return array_values(array_unique(array_map('intval', $ids)));
    }

    private function present(Role $role, User $actor): array
    {
        $canModify = $actor->canAssignRole($role);

        return [
            'id' => $role->id,
            'name' => $role->name,
            'slug' => $role->slug,
            'is_protected' => $role->isProtected(),
            'permissions' => $role->permissions->map->only(['id', 'name', 'slug', 'category'])->values(),
            'permission_ids' => $role->permissions->pluck('id')->values(),
            'users_count' => $role->users_count ?? 0,
            'can_edit' => $canModify && $actor->can('update-roles'),
            'can_delete' => $canModify && ! $role->isProtected() && $actor->can('delete-roles'),
            'created_at' => $role->created_at,
            'updated_at' => $role->updated_at,
        ];
    }

    /**
     * The activity log records the role's own columns; this adds the pivot changes.
     */
    private function logChanges(User $actor, Role $role, string $event, array $changes): void
    {
        $changes = collect($changes)
            ->map(fn ($change) => [
                'attached' => array_values($change['attached'] ?? []),
                'detached' => array_values($change['detached'] ?? []),
            ])
            ->filter(fn ($change) => $change['attached'] !== [] || $change['detached'] !== []);

        if ($changes->isEmpty()) {
            return;
        }

        activity('Role')
            ->performedOn($role)
            ->causedBy($actor)
            ->event($event)
            ->withProperties($changes->all())
            ->log('Role access changed');
    }
}
