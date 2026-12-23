<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Signatures;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Each user's own signature on their profile, and signing IE Technical authorizations with it. */
class UserSignatureTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(Signatures::DISK);
        $this->seed(RolePermissionSeeder::class);
        $this->admin = User::factory()->create(['name' => 'Boss']);
        $this->admin->roles()->attach(Role::superAdmin());
    }

    private function png(string $name = 'signature.png'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='),
        );
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    /** Saves the profile form as the page does: a form posted with _method=PUT. */
    private function saveProfile(User $actor, User $user, array $fields = []): TestResponse
    {
        return $this->actingAs($actor)->post("/api/users/{$user->id}", [
            'name' => $user->name,
            'company_name' => 'Arbella',
            'email' => $user->email,
            'phone_number' => '0123456789',
            ...$fields,
            '_method' => 'PUT',
        ], ['Accept' => 'application/json']);
    }

    private function makeOrder(): Order
    {
        return Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => 'Lefties'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => 'Shifat E Rasul'])->id,
            'style' => '123',
            'item_name' => 'Jkt',
            'item_received' => ['Techpack'],
            'order_qty' => 2000,
            'inquiry_date' => '2026-12-01',
            'costing_requested_date' => '2026-12-01',
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_users_save_replace_and_remove_their_own_signature(): void
    {
        $user = $this->userWith(['read-orders']);
        $disk = Storage::disk(Signatures::DISK);

        $response = $this->saveProfile($user, $user, ['signature' => $this->png()])->assertOk();
        // actingAs() keeps this instance as the signed-in user; requests normally load it fresh.
        $first = $user->refresh()->signature_path;
        $this->assertStringStartsWith("signatures/users/{$user->id}/", $first);
        $disk->assertExists($first);
        $this->assertStringStartsWith("/api/users/{$user->id}/signature?v=", $response->json('signature_url'));
        $response->assertJsonMissingPath('signature_path');

        // It comes with the signed-in user, and only the owner and user admins see it.
        $this->actingAs($user)->getJson('/api/user')->assertJsonPath('signature_url', $response->json('signature_url'));
        $this->actingAs($user)->get("/api/users/{$user->id}/signature")->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs($this->admin)->get("/api/users/{$user->id}/signature")->assertOk();
        $this->actingAs($this->userWith(['read-orders']))->get("/api/users/{$user->id}/signature")->assertForbidden();

        // Saving the profile without a signature keeps it.
        $this->saveProfile($user, $user, ['name' => 'Renamed'])->assertOk()->assertJsonPath('signature_url', $response->json('signature_url'));

        $this->saveProfile($user, $user, ['signature' => $this->png('again.png')])->assertOk();
        $second = $user->fresh()->signature_path;
        $this->assertNotSame($first, $second);
        $disk->assertMissing($first);

        $this->saveProfile($user, $user, ['remove_signature' => '1'])->assertOk()->assertJsonPath('signature_url', null);
        $disk->assertMissing($second);
        $this->actingAs($user)->get("/api/users/{$user->id}/signature")->assertNotFound();
    }

    public function test_nobody_can_set_or_remove_someone_elses_signature(): void
    {
        $user = $this->userWith(['read-orders']);
        $this->saveProfile($user, $user, ['signature' => $this->png()])->assertOk();
        $path = $user->fresh()->signature_path;

        $this->saveProfile($this->admin, $user, ['signature' => $this->png('forged.png')])->assertForbidden();
        $this->saveProfile($this->admin, $user, ['remove_signature' => '1'])->assertForbidden();

        $this->assertSame($path, $user->fresh()->signature_path);
        $this->assertSame([$path], Storage::disk(Signatures::DISK)->allFiles());

        // Other changes by an admin still go through.
        $this->saveProfile($this->admin, $user, ['name' => 'Changed by admin'])->assertOk();
    }

    public function test_the_signature_must_be_an_image(): void
    {
        $user = $this->userWith(['read-orders']);

        $this->saveProfile($user, $user, ['signature' => UploadedFile::fake()->create('signature.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signature' => 'The signature must be a PNG, JPG or WEBP image.']);

        $this->assertSame([], Storage::disk(Signatures::DISK)->allFiles());
    }

    public function test_an_authorization_is_signed_with_a_copy_of_your_saved_signature(): void
    {
        $order = $this->makeOrder();
        $signer = $this->userWith(['read-ie-technical', 'update-ie-technical']);
        $disk = Storage::disk(Signatures::DISK);

        // Nothing saved yet: nothing to sign with.
        $this->actingAs($signer)->getJson("/api/ie-technical/{$order->id}")->assertJsonPath('my_signature_url', null);
        $this->actingAs($signer)->putJson("/api/ie-technical/{$order->id}", ['use_my_signature' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signature' => 'You have no signature saved on your account. Save one first.']);

        $this->saveProfile($signer, $signer, ['signature' => $this->png()])->assertOk();
        // actingAs() keeps this instance as the signed-in user; requests normally load it fresh.
        $mine = $signer->refresh()->signature_path;
        $this->actingAs($signer)->getJson("/api/ie-technical/{$order->id}")->assertJsonPath('my_signature_url', $signer->signatureUrl());

        $this->actingAs($signer)->putJson("/api/ie-technical/{$order->id}", ['use_my_signature' => true])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.authorizer.id', $signer->id);

        $copy = IeTechnical::query()->sole()->signature_path;
        $this->assertStringStartsWith("ie-technical/{$order->id}/", $copy);
        $this->assertNotSame($mine, $copy);
        $this->assertSame($disk->get($mine), $disk->get($copy));

        // Changing or removing the profile signature, or deleting the user, leaves the authorization's copy.
        $this->saveProfile($signer, $signer, ['remove_signature' => '1'])->assertOk();
        $this->actingAs($this->admin)->deleteJson("/api/users/{$signer->id}")->assertOk();
        $disk->assertMissing($mine);
        $disk->assertExists($copy);
        $this->actingAs($this->admin)->get("/api/ie-technical/{$order->id}/signature")->assertOk();
    }

    public function test_you_save_your_signature_once_from_where_you_sign_and_then_sign_with_it(): void
    {
        $order = $this->makeOrder();
        $disk = Storage::disk(Signatures::DISK);
        // Allowed to authorize, not to edit users.
        $signer = $this->userWith(['read-ie-technical', 'update-ie-technical']);

        $this->postJson('/api/profile/signature', ['signature' => $this->png()])->assertUnauthorized();

        $this->actingAs($signer)->postJson('/api/profile/signature', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signature' => 'Draw your signature or upload an image of it.']);
        $this->actingAs($signer)->post('/api/profile/signature', ['signature' => UploadedFile::fake()->create('signature.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['signature' => 'The signature must be a PNG, JPG or WEBP image.']);
        $this->assertSame([], $disk->allFiles());

        $response = $this->actingAs($signer)->post('/api/profile/signature', ['signature' => $this->png()], ['Accept' => 'application/json'])->assertOk();
        $mine = $signer->refresh()->signature_path;
        $this->assertStringStartsWith("signatures/users/{$signer->id}/", $mine);
        $disk->assertExists($mine);
        $response->assertJsonPath('signature_url', $signer->signatureUrl());
        $this->actingAs($signer)->getJson("/api/ie-technical/{$order->id}")->assertJsonPath('my_signature_url', $signer->signatureUrl());

        // From then on it signs in one click.
        $this->actingAs($signer)->putJson("/api/ie-technical/{$order->id}", ['authorized' => true, 'use_my_signature' => true])
            ->assertOk()
            ->assertJsonPath('order.ie_technical.authorizer.id', $signer->id);
        $this->assertSame($disk->get($mine), $disk->get(IeTechnical::query()->sole()->signature_path));

        // Saving another replaces it.
        $this->actingAs($signer)->post('/api/profile/signature', ['signature' => $this->png('new.png')], ['Accept' => 'application/json'])->assertOk();
        $disk->assertMissing($mine);
        $disk->assertExists($signer->refresh()->signature_path);
    }

    public function test_deleting_a_user_deletes_their_signature(): void
    {
        $user = $this->userWith(['read-orders']);
        $this->saveProfile($user, $user, ['signature' => $this->png()])->assertOk();
        $path = $user->fresh()->signature_path;

        $this->actingAs($this->admin)->deleteJson("/api/users/{$user->id}")->assertOk();

        Storage::disk(Signatures::DISK)->assertMissing($path);
        $this->assertNull(User::withTrashed()->find($user->id)->signature_path);
    }
}
