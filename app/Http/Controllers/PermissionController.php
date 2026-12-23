<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PermissionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();

        $permissions = Permission::query()
            ->orderBy('category')
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'category'])
            ->map(fn (Permission $permission) => $this->present($permission, $actor));

        return response()->json($permissions);
    }

    /**
     * Permissions grouped by resource for the role form. "grantable" tells the
     * form which boxes the current user may tick (only permissions they hold).
     */
    public function byCategory(Request $request): JsonResponse
    {
        $actor = $request->user();

        $groups = Permission::groupedByCategory()->map(fn (array $group) => [
            ...$group,
            'permissions' => $group['permissions']->map(fn (Permission $permission) => $this->present($permission, $actor))->values(),
        ]);

        return response()->json($groups);
    }

    private function present(Permission $permission, $actor): array
    {
        return [
            'id' => $permission->id,
            'name' => $permission->name,
            'slug' => $permission->slug,
            'category' => $permission->category,
            'action' => $permission->action,
            'grantable' => $actor->hasPermission($permission->slug),
        ];
    }
}
