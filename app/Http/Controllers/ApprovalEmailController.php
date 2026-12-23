<?php

namespace App\Http\Controllers;

use App\Models\ApprovalEmail;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ApprovalEmailController extends Controller
{
    private const MAX_EMAIL_LENGTH = 255;

    private const TAKEN_MESSAGE = 'This email is already in the approval list.';

    /**
     * Every approval email, in alphabetical order.
     */
    public function index(): JsonResponse
    {
        $approvalEmails = ApprovalEmail::query()
            ->with('creator:id,name')
            ->orderBy('email')
            ->get()
            ->map(fn (ApprovalEmail $approvalEmail) => $this->present($approvalEmail));

        return response()->json($approvalEmails);
    }

    /**
     * The users with a superior role (config permissions.superior_roles), for
     * the add and edit forms' "Superior" picker: choosing one fills in their
     * email. Open to anyone who may add or edit an approval email, so it does
     * not need the read-users permission.
     */
    public function superiors(Request $request): JsonResponse
    {
        abort_unless($request->user()->canAny(['create-approval-email', 'update-approval-email']), 403);

        return response()->json($this->superiorUsers()->orderBy('name')->get(['id', 'name', 'email']));
    }

    /**
     * The "Set Superior Email" button: adds the email of every user with a
     * superior role to the approval list. Emails already in the list are
     * left as they are, and nothing is removed.
     *
     * Returns the records added, the superior emails that were already in the
     * list, and how many superiors there are (0 when no user has the role).
     */
    public function addSuperiors(Request $request): JsonResponse
    {
        $emails = $this->superiorUsers()
            ->orderBy('email')
            ->pluck('email')
            ->map(fn (string $email) => Str::lower(trim($email)))
            ->unique()
            ->values();

        $listed = ApprovalEmail::query()->whereIn('email', $emails)->pluck('email')->all();
        $added = [];

        foreach ($emails->diff($listed) as $email) {
            try {
                $added[] = $this->present($this->withDetails(ApprovalEmail::query()->create([
                    'email' => $email,
                    'created_by' => $request->user()->id,
                ])));
            } catch (UniqueConstraintViolationException) {
                // Someone added the same email a moment ago.
                $listed[] = $email;
            }
        }

        return response()->json([
            'added' => $added,
            'already_listed' => array_values($listed),
            'superiors' => $emails->count(),
        ], $added ? 201 : 200);
    }

    public function show(ApprovalEmail $approvalEmail): JsonResponse
    {
        return response()->json($this->present($this->withDetails($approvalEmail)));
    }

    public function store(Request $request): JsonResponse
    {
        $email = $this->validatedEmail($request);

        try {
            $approvalEmail = ApprovalEmail::query()->create([
                'email' => $email,
                'created_by' => $request->user()->id,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Someone added the same email a moment ago.
            throw ValidationException::withMessages(['email' => self::TAKEN_MESSAGE]);
        }

        return response()->json($this->present($this->withDetails($approvalEmail)), 201);
    }

    public function update(Request $request, ApprovalEmail $approvalEmail): JsonResponse
    {
        $email = $this->validatedEmail($request, $approvalEmail);

        try {
            $approvalEmail->update(['email' => $email]);
        } catch (UniqueConstraintViolationException) {
            // Someone saved the same email a moment ago.
            throw ValidationException::withMessages(['email' => self::TAKEN_MESSAGE]);
        }

        return response()->json($this->present($this->withDetails($approvalEmail)));
    }

    public function destroy(ApprovalEmail $approvalEmail): JsonResponse
    {
        $approvalEmail->delete();

        return response()->json(['message' => 'Approval email deleted']);
    }

    /**
     * The submitted email, trimmed and lowercased. It must not already be in
     * the list; on update the record's own email is ignored.
     */
    private function validatedEmail(Request $request, ?ApprovalEmail $approvalEmail = null): string
    {
        $request->merge(['email' => Str::lower(trim((string) $request->input('email')))]);

        $unique = Rule::unique('approval_emails', 'email');

        if ($approvalEmail) {
            $unique->ignore($approvalEmail->id);
        }

        return $request->validate(
            ['email' => ['required', 'string', 'email', 'max:'.self::MAX_EMAIL_LENGTH, $unique]],
            ['email.unique' => self::TAKEN_MESSAGE],
            ['email' => 'email address'],
        )['email'];
    }

    /**
     * Users with a superior role and an email address.
     */
    private function superiorUsers(): Builder
    {
        return User::query()
            ->whereHas('roles', fn (Builder $roles) => $roles->whereIn('slug', config('permissions.superior_roles', [])))
            ->whereNotNull('email')
            ->where('email', '!=', '');
    }

    private function withDetails(ApprovalEmail $approvalEmail): ApprovalEmail
    {
        return $approvalEmail->load('creator:id,name');
    }

    private function present(ApprovalEmail $approvalEmail): array
    {
        return [
            'id' => $approvalEmail->id,
            'email' => $approvalEmail->email,
            'creator' => $approvalEmail->creator?->only(['id', 'name']),
            'created_at' => $approvalEmail->created_at,
            'updated_at' => $approvalEmail->updated_at,
        ];
    }
}
