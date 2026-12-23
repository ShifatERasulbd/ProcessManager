<?php

namespace Tests\Feature;

use App\Models\BuyingOffice;
use App\Models\Customer;
use App\Models\FabricMill;
use App\Models\IeTechnical;
use App\Models\Order;
use App\Models\OrderSupplierEmail;
use App\Models\OrderSupplierReply;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\SupplierCategory;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** The search box at the top of every page. */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        config(['app.local_timezone' => 'Asia/Dhaka']);
        $this->travelTo(Carbon::parse('2026-12-22 12:00', 'Asia/Dhaka'));

        $this->admin = User::factory()->create(['name' => 'Boss', 'email' => 'boss@arbella.test']);
        $this->admin->roles()->attach(Role::superAdmin());
    }

    private function makeOrder(string $style, array $fields = []): Order
    {
        $order = Order::query()->create([
            'buying_office_id' => BuyingOffice::query()->firstOrCreate(['name' => $fields['office'] ?? 'Canary'])->id,
            'customer_id' => Customer::query()->firstOrCreate(['name' => $fields['customer'] ?? 'Alpha Retail'])->id,
            'style' => $style,
            'item_name' => $fields['item'] ?? 'Jkt',
            'item_received' => ['Image'],
            'order_qty' => $fields['qty'] ?? 1000,
            'inquiry_date' => $fields['inquiry_date'] ?? '2026-12-01',
            'costing_requested_date' => '2026-12-02',
            'created_by' => ($fields['by'] ?? $this->admin)->id,
        ]);
        $order->forceFill(array_diff_key($fields, array_flip(['office', 'customer', 'item', 'qty', 'inquiry_date', 'by'])))->save();
        IeTechnical::startFor($order);

        return $order;
    }

    private function userWith(array $permissions): User
    {
        $user = User::factory()->create();
        $role = Role::query()->create(['name' => 'Role '.uniqid(), 'slug' => 'role-'.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('slug', $permissions)->pluck('id'));
        $user->roles()->attach($role);

        return $user;
    }

    private function search(string $query, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->admin)->getJson('/api/search?'.http_build_query(['q' => $query]))->assertOk();
    }

    /** The response's lists by key. */
    private function lists(TestResponse $response): array
    {
        return collect($response->json('groups'))->keyBy('key')->all();
    }

    public function test_the_exact_style_comes_first(): void
    {
        $this->makeOrder('1342');
        $exact = $this->makeOrder('34');
        $this->makeOrder('340');
        $this->makeOrder('77');

        $orders = $this->lists($this->search('34'))['orders'];

        $this->assertSame(3, $orders['total']);
        $this->assertSame($exact->id, $orders['items'][0]['id']);
        $this->assertTrue($orders['items'][0]['exact']);
        $this->assertSame('Style 34 · Jkt', $orders['items'][0]['title']);
        $this->assertSame("/order/{$exact->id}", $orders['items'][0]['url']);
        $this->assertSame([['label' => 'Style', 'value' => '34']], $orders['items'][0]['matched']);
        // "340" starts with it, so it comes before "1342", which only has it inside.
        $this->assertSame(['340', '1342'], array_map(fn ($item) => explode(' ', $item['title'])[1], array_slice($orders['items'], 1)));
        $this->assertFalse($orders['items'][1]['exact']);
    }

    public function test_an_order_by_its_number(): void
    {
        $this->makeOrder('A');
        $order = $this->makeOrder('B');

        $response = $this->search("#{$order->id}")
            ->assertJsonPath('understood', [['type' => 'order', 'label' => 'Order', 'value' => "#{$order->id}"]]);
        $orders = $this->lists($response)['orders'];

        $this->assertSame(1, $orders['total']);
        $this->assertTrue($orders['items'][0]['exact']);
        $this->assertSame([['label' => 'Order', 'value' => "#{$order->id}"]], $orders['items'][0]['matched']);
        // Nothing else can have an order number.
        $this->assertSame(['orders'], array_keys($this->lists($response)));

        $this->search('#999')->assertJsonPath('groups', []);
    }

    public function test_a_field_searches_only_that_field_and_the_lists_that_have_it(): void
    {
        $theirs = $this->makeOrder('A1', ['customer' => 'Alpha Retail']);
        $this->makeOrder('A2', ['customer' => 'Beta Stores', 'item' => 'Alpha Jkt']);
        Supplier::query()->create(['name' => 'Alpha Zippers']);

        $groups = $this->lists($this->search('customer: alpha'));

        $this->assertSame(['orders', 'customers'], array_keys($groups));
        $this->assertSame([$theirs->id], array_column($groups['orders']['items'], 'id'));
        $this->assertSame([['label' => 'Customer', 'value' => 'Alpha Retail']], $groups['orders']['items'][0]['matched']);
        $this->assertSame('Alpha Retail', $groups['customers']['items'][0]['title']);
        $this->assertSame('1 order', $groups['customers']['items'][0]['subtitle']);
        // From the customer to its orders.
        $this->assertSame([['label' => 'Its orders', 'query' => 'customer: "Alpha Retail"']], $groups['customers']['items'][0]['actions']);

        // The plain word finds all three.
        $groups = $this->lists($this->search('alpha'));
        $this->assertSame(2, $groups['orders']['total']);
        $this->assertSame('Alpha Zippers', $groups['suppliers']['items'][0]['title']);
    }

    public function test_every_word_must_match_one_field_or_another(): void
    {
        $wanted = $this->makeOrder('S1', ['office' => 'Canary', 'item' => 'Jkt']);
        $this->makeOrder('S2', ['office' => 'Canary', 'item' => 'Pant']);
        $this->makeOrder('S3', ['office' => 'Pacific', 'item' => 'Jkt']);

        $orders = $this->lists($this->search('canary jkt'))['orders'];

        $this->assertSame(1, $orders['total']);
        $this->assertSame($wanted->id, $orders['items'][0]['id']);
        $this->assertEqualsCanonicalizing(
            [['label' => 'Buying office', 'value' => 'Canary'], ['label' => 'Item', 'value' => 'Jkt']],
            $orders['items'][0]['matched'],
        );
    }

    public function test_orders_by_any_of_their_dates(): void
    {
        $inquired = $this->makeOrder('D1', ['inquiry_date' => '2026-12-05']);
        $submitted = $this->makeOrder('D2', ['costing_requested_date' => '2026-12-05']);
        $this->makeOrder('D3', ['inquiry_date' => '2026-12-06']);

        foreach (['5 Dec 2026', '05/12/2026', '2026-12-05', 'dec 5'] as $input) {
            $orders = $this->lists($this->search($input))['orders'];
            $this->assertEqualsCanonicalizing([$inquired->id, $submitted->id], array_column($orders['items'], 'id'), $input);
        }

        $orders = collect($this->lists($this->search('5 Dec 2026'))['orders']['items'])->keyBy('id');
        $this->assertSame([['label' => 'Inquiry', 'value' => '5 Dec 2026']], $orders[$inquired->id]['matched']);
        $this->assertSame([['label' => 'Buyer deadline', 'value' => '5 Dec 2026']], $orders[$submitted->id]['matched']);

        // Created today, in Dhaka; and a range takes both.
        $this->assertSame(3, $this->lists($this->search('today'))['orders']['total']);
        $this->assertSame(3, $this->lists($this->search('5 dec to 6 dec'))['orders']['total']);
    }

    public function test_orders_by_where_they_stand(): void
    {
        $missing = $this->makeOrder('M1');
        $this->makeOrder('M2', [
            'fabric_mill_id' => FabricMill::query()->create(['name' => 'Mill'])->id,
            'fabric_price' => 2,
            'down_supplier_id' => ($supplier = Supplier::query()->create(['name' => 'YKK']))->id,
            'down_price' => 3,
            'zipper_supplier_id' => $supplier->id,
            'zipper_price' => 1,
            'fob_price' => 18,
            'approval' => Order::APPROVAL_APPROVED,
        ]);

        $orders = $this->lists($this->search('missing sourcing'))['orders'];
        $this->assertSame([$missing->id], array_column($orders['items'], 'id'));
        $this->assertSame([['label' => 'In progress', 'tone' => 'blue'], ['label' => 'Sourcing 0/7', 'tone' => 'slate']], $orders['items'][0]['badges']);
        $this->assertSame([['label' => 'IE', 'done' => false], ['label' => 'CAD', 'done' => false], ['label' => 'Sample', 'done' => false], ['label' => 'Sourcing', 'done' => false]], $orders['items'][0]['steps']);

        $approved = $this->lists($this->search('approved'))['orders'];
        $this->assertSame(['Style M2 · Jkt'], array_column($approved['items'], 'title'));
        $this->assertSame([['label' => 'Approved', 'tone' => 'emerald']], $approved['items'][0]['badges']);
        $this->assertSame(1, $this->lists($this->search('not approved'))['orders']['total']);
    }

    public function test_an_order_is_pending_approval_only_once_its_sourcing_is_complete_too(): void
    {
        $finished = function (Order $order): Order {
            $order->ieTechnical()->firstOrFail()->forceFill(['smv' => 18.5, 'cm' => 1.45, 'authorized_on' => '2026-12-10'])->save();
            \App\Models\CadEntry::query()->create(['order_id' => $order->id, 'fabric_consumption' => 1.85, 'fabric_consumption_unit' => 'yds']);
            \App\Models\Sample::query()->forceCreate(['order_id' => $order->id, 'dev_sample_required' => true, 'dev_sample_qty' => 6, 'submission_date' => '2026-12-12']);

            return $order;
        };
        $unsourced = $finished($this->makeOrder('U1'));
        $ready = $finished($this->makeOrder('R1', [
            'fabric_mill_id' => FabricMill::query()->create(['name' => 'Mill'])->id,
            'fabric_price' => 2,
            'down_supplier_id' => ($supplier = Supplier::query()->create(['name' => 'YKK']))->id,
            'down_price' => 3,
            'zipper_supplier_id' => $supplier->id,
            'zipper_price' => 1,
            'fob_price' => 18,
        ]));

        $pending = $this->lists($this->search('pending approval'))['orders'];
        $this->assertSame([$ready->id], array_column($pending['items'], 'id'));
        $this->assertSame([['label' => 'Pending approval', 'tone' => 'amber']], $pending['items'][0]['badges']);

        $working = $this->lists($this->search('in progress'))['orders'];
        $this->assertSame([$unsourced->id], array_column($working['items'], 'id'));
        $this->assertSame([['label' => 'In progress', 'tone' => 'blue'], ['label' => 'Sourcing 0/7', 'tone' => 'slate']], $working['items'][0]['badges']);
        $this->assertSame(['IE' => true, 'CAD' => true, 'Sample' => true, 'Sourcing' => false], array_column($working['items'][0]['steps'], 'done', 'label'));
    }

    public function test_my_orders(): void
    {
        $merchant = $this->userWith(['read-orders']);
        $mine = $this->makeOrder('MINE', ['by' => $merchant]);
        $this->makeOrder('THEIRS');

        $groups = $this->lists($this->search('my orders', $merchant));

        $this->assertSame(['orders'], array_keys($groups));
        $this->assertSame([$mine->id], array_column($groups['orders']['items'], 'id'));
    }

    public function test_emails_by_address_subject_and_order(): void
    {
        $order = $this->makeOrder('E1', ['approval' => Order::APPROVAL_APPROVED]);
        $sent = OrderSupplierEmail::query()->create([
            'order_id' => $order->id,
            'from_address' => 'boss@arbella.test',
            'recipients' => [['email' => 'sales@alpha.test', 'name' => 'Alpha Fabrics', 'supplier_id' => null]],
            'cc' => [],
            'bcc' => [],
            'subject' => 'Costing request: Style E1',
            'message' => 'Please quote.',
            'attachments' => [],
            'status' => OrderSupplierEmail::STATUS_SENT,
            'sent_by' => $this->admin->id,
        ]);
        $reply = OrderSupplierReply::query()->create([
            'order_id' => $order->id,
            'order_supplier_email_id' => $sent->id,
            'internet_message_id' => '<r1@alpha.test>',
            'from_address' => 'sales@alpha.test',
            'from_name' => 'Alpha Fabrics',
            'to' => ['boss@arbella.test'],
            'cc' => [],
            'subject' => 'Re: Costing request: Style E1',
            'body' => 'Our price is 2.10 a yard.',
            'received_at' => now(),
        ]);
        Supplier::query()->create(['name' => 'Alpha Fabrics', 'email' => 'sales@alpha.test']);

        $groups = $this->lists($this->search('sales@alpha.test'));

        $this->assertSame(['suppliers', 'emails'], array_keys($groups));
        $this->assertTrue($groups['suppliers']['items'][0]['exact']);
        $this->assertSame(2, $groups['emails']['total']);
        $emails = collect($groups['emails']['items'])->keyBy('kind');
        $this->assertTrue($emails['sent_email']['exact']);
        $this->assertSame("/email?folder=sent&open={$sent->id}", $emails['sent_email']['url']);
        $this->assertSame('/email?'.http_build_query(['folder' => 'inbox', 'open' => $reply->id, 'search' => $reply->subject]), $emails['received_email']['url']);
        $this->assertStringContainsString('To Alpha Fabrics <sales@alpha.test>', $emails['sent_email']['subtitle']);
        $this->assertStringContainsString('Style E1', $emails['sent_email']['subtitle']);

        // A word in the text of an email, shown around it.
        $found = $this->lists($this->search('yard'))['emails']['items'][0];
        $this->assertSame('received_email', $found['kind']);
        $this->assertSame([['label' => 'Text', 'value' => 'Our price is 2.10 a yard.']], $found['matched']);

        // The order's number finds its emails too.
        $this->assertSame(2, $this->lists($this->search("#{$order->id}"))['emails']['total']);
        // Yours: what you sent, not what you received.
        $this->assertSame(1, $this->lists($this->search('my emails'))['emails']['total']);
    }

    public function test_only_the_lists_the_user_may_see(): void
    {
        $this->makeOrder('P1', ['customer' => 'Pacific']);
        Supplier::query()->create(['name' => 'Pacific Zips']);

        $groups = $this->lists($this->search('pacific', $this->userWith(['read-customers'])));
        $this->assertSame(['customers'], array_keys($groups));
        // Without update-customers, the customer opens on its list.
        $this->assertSame('/customer', $groups['customers']['items'][0]['url']);

        $this->search('pacific', $this->userWith([]))->assertJsonPath('groups', []);

        // A department sees the orders on its own sheet, with its own pages for them.
        $cad = $this->userWith(['read-cad', 'create-cad']);
        $order = $this->lists($this->search('pacific', $cad))['orders']['items'][0];
        $this->assertSame([['label' => 'Add CAD', 'url' => "/cad/add?order={$order['id']}"]], $order['actions']);
        $this->assertSame("/cad/add?order={$order['id']}", $order['url']);
    }

    public function test_guests_cannot_search(): void
    {
        $this->getJson('/api/search?q=x')->assertUnauthorized();
    }

    public function test_a_sentence_asking_for_a_list_gives_that_list(): void
    {
        $this->makeOrder('Z1');
        Supplier::query()->create(['name' => 'YKK Zippers']);
        Supplier::query()->create(['name' => 'Alpha Down']);

        $response = $this->search('i am searching for supplier')
            ->assertJsonPath('understood', [['type' => 'kind', 'label' => 'Only', 'value' => 'Suppliers', 'key' => 'suppliers']])
            ->assertJsonPath('ignored', []);
        $lists = $this->lists($response);

        $this->assertSame(['suppliers'], array_keys($lists));
        $this->assertSame(2, $lists['suppliers']['total']);
        $this->assertSame('/supplier', $lists['suppliers']['url']);

        // With a name after the list's name: that one.
        $lists = $this->lists($this->search('i am looking for supplier ykk'));
        $this->assertSame(['YKK Zippers'], array_column($lists['suppliers']['items'], 'title'));
    }

    public function test_a_supplier_for_something_is_one_in_that_category(): void
    {
        $down = SupplierCategory::query()->create(['name' => 'Down']);
        $zipper = SupplierCategory::query()->create(['name' => 'Zipper']);
        $wanted = Supplier::query()->create(['name' => 'Shifat Traders', 'supplier_category_id' => $down->id]);
        Supplier::query()->create(['name' => 'YKK', 'supplier_category_id' => $zipper->id]);

        foreach (['I am looking for supplier  for down', 'supplier: down', 'down supplier', 'suppliers down'] as $input) {
            $suppliers = $this->lists($this->search($input))['suppliers'] ?? null;
            $this->assertNotNull($suppliers, $input);
            $this->assertSame([$wanted->id], array_column($suppliers['items'], 'id'), $input);
            $this->assertSame([['label' => 'Category', 'value' => 'Down']], $suppliers['items'][0]['matched'], $input);
            // Its category, not its name: found, but not an exact match.
            $this->assertFalse($suppliers['items'][0]['exact'], $input);
        }

        $this->assertTrue($this->lists($this->search('supplier: ykk'))['suppliers']['items'][0]['exact']);
    }

    public function test_a_fields_value_found_nowhere_in_it_is_looked_for_anywhere_in_its_list(): void
    {
        FabricMill::query()->create(['name' => 'Alpha Textiles', 'address' => 'Tongi, Gazipur']);
        FabricMill::query()->create(['name' => 'Beta Mills', 'address' => 'Narayanganj']);

        $response = $this->search('mill for gazipur')
            ->assertJsonPath('understood', [
                ['type' => 'kind', 'label' => 'Only', 'value' => 'Fabric mills', 'key' => 'fabric_mills'],
                ['type' => 'text', 'label' => 'Word', 'value' => 'gazipur'],
            ]);
        $mills = $this->lists($response)['fabric_mills'];
        $this->assertSame(['Alpha Textiles'], array_column($mills['items'], 'title'));
        $this->assertSame([['label' => 'Address', 'value' => 'Tongi, Gazipur']], $mills['items'][0]['matched']);
    }

    public function test_words_found_nowhere_are_left_out_rather_than_finding_nothing(): void
    {
        $wanted = $this->makeOrder('W1', ['customer' => 'Shifat E Rasul', 'item' => 'Jkt']);
        $this->makeOrder('W2', ['customer' => 'Other', 'item' => 'Jkt']);

        $response = $this->search('i want jkt of shifat xyzzy')
            ->assertJsonPath('ignored', ['xyzzy'])
            ->assertJsonPath('understood', [['type' => 'text', 'label' => 'Words', 'value' => 'jkt + shifat']]);
        $this->assertSame([$wanted->id], array_column($this->lists($response)['orders']['items'], 'id'));

        // Every word found somewhere, just not together: nothing, rather than guessing.
        $this->search('W2 shifat')->assertJsonPath('groups', [])->assertJsonPath('ignored', []);
        // A word of one or two letters is too little to go on.
        $this->search('xyzzy co')->assertJsonPath('groups', []);
    }

    public function test_a_lists_name_inside_a_name_is_searched_for_as_a_word(): void
    {
        Customer::query()->create(['name' => 'Blue Mill Co']);

        // No fabric mill is called that, so every list is searched with "mill" as a word.
        $lists = $this->lists($this->search('blue mill co'));
        $this->assertSame(['customers'], array_keys($lists));
        $this->assertSame('Blue Mill Co', $lists['customers']['items'][0]['title']);
        $this->assertTrue($lists['customers']['items'][0]['exact']);
    }

    public function test_the_users_own_wildcards_are_matched_as_they_are(): void
    {
        $this->makeOrder('500');
        $this->makeOrder('5_0');

        $this->search('5%')->assertJsonPath('groups', []);
        $orders = $this->lists($this->search('5_0'))['orders'];
        $this->assertSame(['Style 5_0 · Jkt'], array_column($orders['items'], 'title'));
    }

    public function test_nothing_typed_finds_nothing(): void
    {
        $this->makeOrder('A');

        $this->search('')->assertExactJson(['query' => '', 'understood' => [], 'ignored' => [], 'groups' => []]);
        $this->search('   ')->assertJsonPath('groups', []);
    }
}
