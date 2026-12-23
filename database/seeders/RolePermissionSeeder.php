<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates the permissions listed in config/permissions.php and the Super Admin
 * role. Safe to run again: it only adds what is missing. Run it after adding a
 * resource to config/permissions.php.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $actions = config('permissions.actions');

        foreach (config('permissions.resources') as $resource => $label) {
            foreach ($actions as $action) {
                Permission::query()->updateOrCreate(
                    ['slug' => "{$action}-{$resource}"],
                    ['name' => Str::headline($action).' '.$label, 'category' => $resource],
                );
            }
        }

        $superAdmin = Role::withTrashed()->firstOrNew(['slug' => config('permissions.super_admin_role')]);
        $superAdmin->name = $superAdmin->name ?: 'Super Admin';
        $superAdmin->deleted_at = null;
        $superAdmin->save();

        // Super Admin passes every check anyway; syncing keeps the role list accurate.
        $superAdmin->permissions()->sync(Permission::query()->pluck('id'));

        // Without a Super Admin nobody could open the Roles page, so the first
        // run gives the role to the oldest account. Change it with:
        // php artisan user:assign-role {email} super-admin
        if ($superAdmin->users()->doesntExist()) {
            $firstUser = User::query()->orderBy('id')->first();

            if ($firstUser) {
                $superAdmin->users()->attach($firstUser->id);
                $this->command?->info("Gave the Super Admin role to {$firstUser->email}.");
            } else {
                $this->command?->warn('No users yet. Run "php artisan user:assign-role {email} super-admin" after creating one.');
            }
        }
    }
}
