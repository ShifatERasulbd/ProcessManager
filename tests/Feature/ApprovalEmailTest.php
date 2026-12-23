<?php

namespace Tests\Feature;

use App\Models\ApprovalEmail;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovalEmailTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create();
        $this->admin->roles()->attach(Role::superAdmin());
    }

    private function addEmail(string $email): ApprovalEmail
    {
        return ApprovalEmail::query()->create(['email' => $email, 'created_by' => $this->admin->id]);
    }

    public function test_index_lists_emails_in_order_with_their_creator(): void
    {
        $this->addEmail('zed@example.com');
        $this->addEmail('amy@example.com');

        $this->actingAs($this->admin)->getJson('/api/approval-email')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.email', 'amy@example.com')
            ->assertJsonPath('1.email', 'zed@example.com')
            ->assertJsonPath('0.creator.name', $this->admin->name);
    }

    public function test_store_adds_a_trimmed_lowercased_email(): void
    {
        $this->actingAs($this->admin)->postJson('/api/approval-email', ['email' => '  Boss@Example.COM '])
            ->assertCreated()
            ->assertJsonPath('email', 'boss@example.com')
            ->assertJsonPath('creator.id', $this->admin->id);

        $this->assertDatabaseHas('approval_emails', ['email' => 'boss@example.com', 'created_by' => $this->admin->id]);
    }

    public function test_store_rejects_a_duplicate_ignoring_case(): void
    {
        $this->addEmail('boss@example.com');

        $this->actingAs($this->admin)->postJson('/api/approval-email', ['email' => 'BOSS@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'already in the approval list']);

        $this->assertDatabaseCount('approval_emails', 1);
    }

    public function test_store_rejects_missing_and_invalid_emails(): void
    {
        $this->actingAs($this->admin)->postJson('/api/approval-email', ['email' => ''])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->actingAs($this->admin)->postJson('/api/approval-email', ['email' => 'not-an-email'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('approval_emails', 0);
    }

    public function test_show_returns_one_email(): void
    {
        $approvalEmail = $this->addEmail('boss@example.com');

        $this->actingAs($this->admin)->getJson("/api/approval-email/{$approvalEmail->id}")
            ->assertOk()
            ->assertJsonPath('id', $approvalEmail->id)
            ->assertJsonPath('email', 'boss@example.com');

        $this->actingAs($this->admin)->getJson('/api/approval-email/999')->assertNotFound();
    }

    public function test_update_changes_the_email(): void
    {
        $approvalEmail = $this->addEmail('old@example.com');

        $this->actingAs($this->admin)->putJson("/api/approval-email/{$approvalEmail->id}", ['email' => 'New@Example.com'])
            ->assertOk()
            ->assertJsonPath('email', 'new@example.com');

        $this->assertSame('new@example.com', $approvalEmail->fresh()->email);
    }

    public function test_update_may_keep_its_own_email_but_not_take_another(): void
    {
        $approvalEmail = $this->addEmail('mine@example.com');
        $this->addEmail('taken@example.com');

        $this->actingAs($this->admin)->putJson("/api/approval-email/{$approvalEmail->id}", ['email' => 'mine@example.com'])
            ->assertOk();

        $this->actingAs($this->admin)->putJson("/api/approval-email/{$approvalEmail->id}", ['email' => 'taken@example.com'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertSame('mine@example.com', $approvalEmail->fresh()->email);
    }

    public function test_destroy_deletes_the_email(): void
    {
        $approvalEmail = $this->addEmail('boss@example.com');

        $this->actingAs($this->admin)->deleteJson("/api/approval-email/{$approvalEmail->id}")
            ->assertOk();

        $this->assertDatabaseMissing('approval_emails', ['id' => $approvalEmail->id]);
    }

    public function test_every_action_needs_its_permission(): void
    {
        $approvalEmail = $this->addEmail('boss@example.com');
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/approval-email')->assertForbidden();
        $this->actingAs($user)->postJson('/api/approval-email', ['email' => 'new@example.com'])->assertForbidden();
        $this->actingAs($user)->getJson("/api/approval-email/{$approvalEmail->id}")->assertForbidden();
        $this->actingAs($user)->putJson("/api/approval-email/{$approvalEmail->id}", ['email' => 'new@example.com'])->assertForbidden();
        $this->actingAs($user)->deleteJson("/api/approval-email/{$approvalEmail->id}")->assertForbidden();

        $this->assertSame('boss@example.com', $approvalEmail->fresh()->email);
    }

    public function test_superiors_lists_only_users_with_a_superior_role_by_name(): void
    {
        $zara = $this->superior(['name' => 'Zara', 'email' => 'zara@example.com']);
        $amir = $this->superior(['name' => 'Amir', 'email' => 'amir@example.com'], 'superior');
        User::factory()->create(['name' => 'Not a superior']);
        $this->superior(['name' => 'Gone'])->delete();

        $this->actingAs($this->admin)->getJson('/api/approval-email/superiors')
            ->assertOk()
            ->assertExactJson([
                ['id' => $amir->id, 'name' => 'Amir', 'email' => 'amir@example.com'],
                ['id' => $zara->id, 'name' => 'Zara', 'email' => 'zara@example.com'],
            ]);
    }

    public function test_add_superiors_adds_every_superior_email_once(): void
    {
        $this->superior(['email' => 'Nagl@Example.com']);
        $this->superior(['email' => 'second@example.com'], 'superior');
        User::factory()->create(['email' => 'staff@example.com']);

        $this->actingAs($this->admin)->postJson('/api/approval-email/superiors')
            ->assertCreated()
            ->assertJsonCount(2, 'added')
            ->assertJsonPath('added.0.email', 'nagl@example.com')
            ->assertJsonPath('added.0.creator.id', $this->admin->id)
            ->assertJsonPath('added.1.email', 'second@example.com')
            ->assertJsonPath('already_listed', [])
            ->assertJsonPath('superiors', 2);

        $this->assertDatabaseHas('approval_emails', ['email' => 'nagl@example.com', 'created_by' => $this->admin->id]);
        $this->assertDatabaseMissing('approval_emails', ['email' => 'staff@example.com']);

        // A second click adds nothing.
        $this->actingAs($this->admin)->postJson('/api/approval-email/superiors')
            ->assertOk()
            ->assertJsonPath('added', [])
            ->assertJsonCount(2, 'already_listed');

        $this->assertDatabaseCount('approval_emails', 2);
    }

    public function test_add_superiors_keeps_the_emails_already_in_the_list(): void
    {
        $this->addEmail('it1@example.com');
        $this->superior(['email' => 'nagl@example.com']);

        $this->actingAs($this->admin)->postJson('/api/approval-email/superiors')->assertCreated();

        $this->assertDatabaseHas('approval_emails', ['email' => 'it1@example.com']);
        $this->assertDatabaseHas('approval_emails', ['email' => 'nagl@example.com']);
    }

    public function test_add_superiors_reports_when_no_user_has_the_role(): void
    {
        $this->actingAs($this->admin)->postJson('/api/approval-email/superiors')
            ->assertOk()
            ->assertJsonPath('added', [])
            ->assertJsonPath('superiors', 0);

        $this->assertDatabaseCount('approval_emails', 0);
    }

    public function test_add_superiors_needs_the_create_permission(): void
    {
        $this->superior(['email' => 'nagl@example.com']);

        $this->actingAs($this->userWith(['update-approval-email']))->postJson('/api/approval-email/superiors')->assertForbidden();
        $this->actingAs($this->userWith(['create-approval-email']))->postJson('/api/approval-email/superiors')->assertCreated();
    }

    public function test_superiors_is_open_to_whoever_may_add_or_edit_approval_emails(): void
    {
        foreach (['create-approval-email', 'update-approval-email'] as $permission) {
            $this->actingAs($this->userWith([$permission]))->getJson('/api/approval-email/superiors')->assertOk();
        }

        $this->actingAs($this->userWith(['read-approval-email']))->getJson('/api/approval-email/superiors')->assertForbidden();
        $this->actingAs(User::factory()->create())->getJson('/api/approval-email/superiors')->assertForbidden();
    }

    public function test_guests_are_rejected(): void
    {
        $this->getJson('/api/approval-email')->assertUnauthorized();
        $this->getJson('/api/approval-email/superiors')->assertUnauthorized();
        $this->postJson('/api/approval-email/superiors')->assertUnauthorized();
    }

    /**
     * A user with a superior role. Both spellings in config are superior
     * roles; "supirior" is the one the live database uses.
     */
    private function superior(array $attributes = [], string $slug = 'supirior'): User
    {
        $role = Role::query()->firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]);
        $user = User::factory()->create($attributes);
        $user->roles()->attach($role);

        return $user;
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }
}
