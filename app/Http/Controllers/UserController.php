<?php

namespace App\Http\Controllers;

use App\Mail\UserCreatedMail;
use App\Models\Role;
use App\Models\User;
use App\Services\SupplierMail\SendAsUser;
use App\Support\Signatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class UserController extends Controller
{
    private function storeAvatarUpload(Request $request, ?string $oldAvatar = null): ?string
    {
        if (! $request->hasFile('avatar')) {
            return $oldAvatar;
        }

        $file = $request->file('avatar');
        $directory = public_path('uploads/users');

        if (! File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $extension = $file->getClientOriginalExtension() ?: 'jpg';
        $filename = Str::uuid()->toString().'.'.$extension;
        $file->move($directory, $filename);

        if (! empty($oldAvatar)) {
            $oldPath = public_path(ltrim($oldAvatar, '/'));
            if (File::exists($oldPath)) {
                File::delete($oldPath);
            }
        }

        return '/uploads/users/'.$filename;
    }

    private function presentUser(User $user): array
    {
        $user->loadMissing('roles:id,name,slug');

        $userData = $user->toArray();
        $userData['roles'] = $user->roles->map->only(['id', 'name', 'slug'])->values()->all();
        $userData['role_ids'] = $user->roles->pluck('id')->values()->all();
        $userData['signature_url'] = $user->signatureUrl();

        return $userData;
    }

    private function roleRules(): array
    {
        return [
            'role_ids' => ['sometimes', 'nullable', 'array'],
            'role_ids.*' => ['integer', 'distinct', Rule::exists('roles', 'id')->whereNull('deleted_at')],
        ];
    }

    /**
     * The role list to sync, or null when the request does not change roles.
     * Multipart requests send an empty string (null after trimming) for "no roles".
     */
    private function requestedRoleIds(Request $request, User $actor, string $permission): ?array
    {
        if (! $request->has('role_ids')) {
            return null;
        }

        abort_unless($actor->can($permission), 403, 'You are not allowed to change user roles.');

        return array_values(array_unique(array_map('intval', $request->input('role_ids') ?? [])));
    }

    /**
     * Checks a role change before anything is saved: the actor must be allowed
     * to assign every role being added or removed, and at least one Super
     * Admin must remain.
     */
    private function ensureRoleChangeAllowed(User $actor, ?User $user, array $roleIds): void
    {
        $currentIds = $user ? array_map('intval', $user->roles()->pluck('roles.id')->all()) : [];
        $changedIds = array_merge(array_diff($roleIds, $currentIds), array_diff($currentIds, $roleIds));

        if ($changedIds === []) {
            return;
        }

        $blocked = Role::query()
            ->with('permissions:id,slug')
            ->whereKey($changedIds)
            ->get()
            ->reject(fn (Role $role) => $actor->canAssignRole($role));

        if ($blocked->isNotEmpty()) {
            throw ValidationException::withMessages([
                'role_ids' => 'You cannot assign or remove these roles because they include access you do not have: '
                    .$blocked->pluck('name')->implode(', ').'.',
            ]);
        }

        $superAdmin = Role::superAdmin();

        if ($user && $superAdmin
            && in_array((int) $superAdmin->id, $currentIds, true)
            && ! in_array((int) $superAdmin->id, $roleIds, true)
            && $superAdmin->users()->count() <= 1) {
            throw ValidationException::withMessages([
                'role_ids' => 'At least one user must keep the '.$superAdmin->name.' role.',
            ]);
        }
    }

    private function syncRoles(User $actor, User $user, array $roleIds): void
    {
        $changes = $user->roles()->sync($roleIds);
        $user->unsetRelation('roles');

        if ($changes['attached'] === [] && $changes['detached'] === []) {
            return;
        }

        activity('user')
            ->performedOn($user)
            ->causedBy($actor)
            ->event('updated')
            ->withProperties(['roles' => [
                'attached' => array_values($changes['attached']),
                'detached' => array_values($changes['detached']),
            ]])
            ->log('User roles changed');
    }

    public function index(Request $request): JsonResponse
    {
        $actor = $request->user();

        // can_manage: whether the actor may edit or delete this user (see User::canManageUser).
        $result = User::query()
            ->with('roles.permissions:id,slug')
            ->orderBy('id')
            ->get()
            ->map(fn (User $user) => [
                ...$this->presentUser($user),
                'can_manage' => $actor->canManageUser($user),
            ]);

        return response()->json($result);
    }

    /**
     * The signed-in user, with the roles and permission slugs the frontend uses
     * to show or hide pages and actions.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        $userData = $this->presentUser($user);
        $userData['permissions'] = $user->permission_slugs;
        $userData['is_super_admin'] = $user->isSuperAdmin();
        // Only superiors may approve orders (see User::isSuperior).
        $userData['is_superior'] = $user->isSuperior();
        // Whether their supplier emails go out through their own mailbox.
        $userData['mailbox_connected'] = $user->mailAccount()->exists();

        return response()->json($userData);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $request->user();

        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:100'],
            'company_name'    => ['required', 'string', 'max:255'],
            'phone_number'    => ['required', 'string', 'max:30'],
            'email'           => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password'        => ['required', 'string', 'min:6', 'same:c_password'],
            'c_password'      => ['required', 'string', 'min:6'],
            'avatar'          => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            ...$this->roleRules(),
        ]);

        unset($validated['c_password'], $validated['avatar'], $validated['role_ids']);

        $roleIds = $this->requestedRoleIds($request, $actor, 'create-users');

        if ($roleIds !== null) {
            $this->ensureRoleChangeAllowed($actor, null, $roleIds);
        }

        $validated['avatar'] = $this->storeAvatarUpload($request);

        $user = DB::transaction(function () use ($validated, $roleIds, $actor) {
            $user = User::query()->create($validated);

            if ($roleIds) {
                $this->syncRoles($actor, $user, $roleIds);
            }

            return $user;
        });

        // The model hashes the password on save, so send the one the admin typed.
        $welcomeEmailSent = $this->sendWelcomeEmail($user, $request->input('password'), $actor);

        return response()->json([
            ...$this->presentUser($user),
            'welcome_email_sent' => $welcomeEmailSent,
        ], 201);
    }

    /**
     * Emails a new user their sign-in details, from the admin who created the
     * account, through the admin's own mailbox (see SendAsUser). The account
     * is already saved, so a mail failure is written to the log
     * (storage/logs/laravel.log) and reported back instead of failing the request.
     */
    private function sendWelcomeEmail(
        User $user,
        #[\SensitiveParameter] string $password,
        User $actor,
    ): bool {
        $sendAs = app(SendAsUser::class);

        try {
            Mail::mailer($sendAs->mailer($actor))
                ->to($user)
                ->send(new UserCreatedMail($user, $password, $actor));

            return true;
        } catch (Throwable $exception) {
            // Never add the password (or the SMTP password) to this context.
            Log::error("Welcome email to {$user->email} could not be sent: {$sendAs->describe($exception, $actor)}", [
                'user_id' => $user->id,
                'user_email' => $user->email,
                'created_by' => $actor->id,
                'from' => $actor->email,
                ...$sendAs->server($actor),
                'exception' => $exception,
            ]);

            return false;
        }
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_unless(
            $actor->is($user) || $actor->can('read-users'),
            403,
            'You are not allowed to view this user.'
        );

        return response()->json($this->presentUser($user));
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        if (! $actor->is($user)) {
            abort_unless($actor->can('update-users'), 403, 'You are not allowed to update other users.');
            abort_unless(
                $actor->canManageUser($user),
                403,
                'You cannot modify a user who has access you do not have.'
            );
        }

        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:100'],
            'company_name'    => ['required', 'string', 'max:255'],
            'email'           => [
                'required', 'string', 'email', 'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'phone_number'    => ['required', 'string', 'max:30'],
            'password'   => ['nullable', 'string', 'min:6', 'same:c_password'],
            'c_password' => ['nullable', 'string', 'min:6'],
            'avatar'     => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'signature'  => Signatures::rules(),
            'remove_signature' => ['sometimes', 'boolean'],
            ...$this->roleRules(),
        ], Signatures::messages());

        // A signature stands for its owner: nobody may set or remove another person's.
        $upload = $request->file('signature');
        $removeSignature = $request->boolean('remove_signature');
        abort_if(
            ($upload !== null || $removeSignature) && ! $actor->is($user),
            403,
            'Only the user can change their own signature.'
        );

        unset($validated['c_password'], $validated['avatar'], $validated['role_ids'], $validated['signature'], $validated['remove_signature']);

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $roleIds = $this->requestedRoleIds($request, $actor, 'update-users');

        if ($roleIds !== null) {
            $this->ensureRoleChangeAllowed($actor, $user, $roleIds);
        }

        $validated['avatar'] = $this->storeAvatarUpload($request, $user->avatar);

        $oldSignature = $user->signature_path;
        $newSignature = $upload !== null ? Signatures::store($upload, "signatures/users/{$user->id}") : null;

        try {
            DB::transaction(function () use ($user, $validated, $roleIds, $actor, $upload, $removeSignature, $newSignature) {
                $user->fill($validated);
                if ($upload !== null || $removeSignature) {
                    $user->signature_path = $newSignature;
                }
                $user->save();

                if ($roleIds !== null) {
                    $this->syncRoles($actor, $user, $roleIds);
                }
            });
        } catch (Throwable $exception) {
            Signatures::delete($newSignature);
            throw $exception;
        }

        if ($oldSignature !== $user->signature_path) {
            Signatures::delete($oldSignature);
        }

        return response()->json($this->presentUser($user->fresh()));
    }

    /**
     * Saves the signed-in user's own signature (replacing any), as on their
     * profile, so they can sign with it in one click wherever a signature is
     * asked for: { signature_url }.
     */
    public function storeOwnSignature(Request $request): JsonResponse
    {
        $request->validate(
            ['signature' => ['required', ...array_diff(Signatures::rules(), ['nullable'])]],
            ['signature.required' => 'Draw your signature or upload an image of it.', ...Signatures::messages()],
        );

        $user = $request->user();
        $oldSignature = $user->signature_path;
        $user->signature_path = Signatures::store($request->file('signature'), "signatures/users/{$user->id}");

        try {
            $user->save();
        } catch (Throwable $exception) {
            Signatures::delete($user->signature_path);
            throw $exception;
        }

        Signatures::delete($oldSignature);

        return response()->json(['signature_url' => $user->signatureUrl()]);
    }

    /** The user's own signature, for them and for those who can see users. */
    public function signature(Request $request, User $user): StreamedResponse
    {
        $actor = $request->user();

        abort_unless(
            $actor->is($user) || $actor->can('read-users'),
            403,
            'You are not allowed to view this signature.'
        );

        return Signatures::response($user->signature_path);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $actor = $request->user();

        abort_if($actor->is($user), 403, 'You cannot delete your own account.');
        abort_unless(
            $actor->canManageUser($user),
            403,
            'You cannot delete a user who has access you do not have.'
        );

        if (! empty($user->avatar)) {
            $avatarPath = public_path(ltrim($user->avatar, '/'));
            if (File::exists($avatarPath)) {
                File::delete($avatarPath);
            }
        }

        // Authorizations they signed keep their own copies.
        Signatures::delete($user->signature_path);
        $user->signature_path = null;
        $user->saveQuietly();

        // Their mailbox password is not kept once they are gone.
        $user->mailAccount()->delete();

        $user->delete();

        return response()->json(['message' => 'User deleted']);
    }
}
