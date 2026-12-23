<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Permission extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'category',
    ];

    protected $hidden = [
        'pivot',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'permission_role');
    }

    /**
     * The action part of the slug: "update" for "update-users".
     */
    public function getActionAttribute(): string
    {
        return Str::before($this->slug, '-');
    }

    /**
     * Permissions grouped by resource, in the order of config('permissions.resources').
     *
     * @return Collection<int, array{category: string, label: string, permissions: Collection}>
     */
    public static function groupedByCategory(): Collection
    {
        $labels = config('permissions.resources', []);
        $categoryOrder = array_flip(array_keys($labels));
        $actionOrder = array_flip(config('permissions.actions', []));

        return static::query()
            ->orderBy('id')
            ->get(['id', 'name', 'slug', 'category'])
            ->groupBy('category')
            ->sortBy(fn ($permissions, $category) => $categoryOrder[$category] ?? PHP_INT_MAX)
            ->map(fn (Collection $permissions, string $category) => [
                'category' => $category,
                'label' => $labels[$category] ?? Str::headline($category),
                'permissions' => $permissions
                    ->sortBy(fn (Permission $permission) => $actionOrder[$permission->action] ?? PHP_INT_MAX)
                    ->values(),
            ])
            ->values();
    }

    public static function categories(): Collection
    {
        return static::query()->distinct()->orderBy('category')->pluck('category');
    }
}
