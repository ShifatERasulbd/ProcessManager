<?php

namespace App\Models;

use App\Support\Signatures;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes, LogsActivity;

    protected $fillable = [
        'name',
        'company_name',
        'phone_number',
        'avatar',
        'email',
        'google_id',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'signature_path',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Where the user's own signature is shown; null until they save one. */
    public function signatureUrl(): ?string
    {
        return Signatures::url("/api/users/{$this->id}/signature", $this->signature_path);
    }

    /** The user's own mailbox, which their supplier emails go out through, if they connected one. */
    public function mailAccount(): HasOne
    {
        return $this->hasOne(UserMailAccount::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user');
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(config('permissions.super_admin_role'));
    }

    public function hasRole(string $slug): bool
    {
        return in_array($slug, $this->role_slugs, true);
    }

    /**
     * Whether the user has a superior role (config permissions.superior_roles).
     * Only superiors may approve orders. This is a role check, not a
     * permission, so the Super Admin bypass does not apply to it.
     */
    public function isSuperior(): bool
    {
        return array_intersect($this->role_slugs, config('permissions.superior_roles', [])) !== [];
    }

    public function getRoleSlugsAttribute(): array
    {
        return $this->roles->pluck('slug')->all();
    }

    /**
     * Every permission slug granted by the user's roles.
     */
    public function getPermissionSlugsAttribute(): array
    {
        $this->loadMissing('roles.permissions');

        return $this->roles
            ->flatMap(fn (Role $role) => $role->permissions->pluck('slug'))
            ->unique()
            ->values()
            ->all();
    }

    public function hasPermission(string $slug): bool
    {
        return $this->isSuperAdmin() || in_array($slug, $this->permission_slugs, true);
    }

    /**
     * A user may assign (or remove) a role only if they already hold every
     * permission in it, so nobody can grant more access than they have.
     * Only a Super Admin can assign the Super Admin role.
     */
    public function canAssignRole(Role $role): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($role->isSuperAdmin()) {
            return false;
        }

        $role->loadMissing('permissions');

        return $role->permissions->pluck('slug')->diff($this->permission_slugs)->isEmpty();
    }

    /**
     * A user may edit or delete another user only if that user has no access
     * the acting user lacks. Everyone may edit their own profile.
     */
    public function canManageUser(User $target): bool
    {
        if ($this->isSuperAdmin() || $this->is($target)) {
            return true;
        }

        $target->loadMissing('roles.permissions');

        return $target->roles->every(fn (Role $role) => $this->canAssignRole($role));
    }

     public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('user')
            ->logFillable()
            ->logOnly(['signature_path'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }
}





