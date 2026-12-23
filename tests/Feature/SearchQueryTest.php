<?php

namespace Tests\Feature;

use App\Services\Search\SearchQuery;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** How the search box's input is read before anything is searched. */
class SearchQueryTest extends TestCase
{
    private Carbon $now;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.local_timezone' => 'Asia/Dhaka']);
        // Tuesday, 22 Dec 2026, 1 am in Dhaka: still the 21st in UTC.
        $this->now = Carbon::parse('2026-12-22 01:00', 'Asia/Dhaka');
    }

    private function parse(string $input): SearchQuery
    {
        return SearchQuery::parse($input, $this->now);
    }

    public function test_an_order_number(): void
    {
        foreach (['#12', 'order 12', 'order #12', 'order no: 12', 'Order ID = 12', '  #12  '] as $input) {
            $query = $this->parse($input);
            $this->assertSame(12, $query->orderId, $input);
            $this->assertSame([], $query->terms, $input);
        }

        // Not a number: only orders, searched for the words.
        $query = $this->parse('order jkt');
        $this->assertNull($query->orderId);
        $this->assertSame('orders', $query->only);
        $this->assertSame(['jkt'], $query->terms);
    }

    public function test_a_field_and_its_value(): void
    {
        $this->assertSame(['style' => '34'], $this->parse('style 34')->fields);
        $this->assertSame(['customer' => 'shifat e rasul'], $this->parse('customer shifat e rasul')->fields);
        $this->assertSame(['customer' => 'H&M'], $this->parse('buyer: H&M')->fields);
        $this->assertSame(['fabric_mill' => 'Alpha Textiles'], $this->parse('fabric mill: "Alpha Textiles"')->fields);
        $this->assertSame(['buying_office' => 'canary'], $this->parse('buying office canary')->fields);

        // Several, each value running to the next field; words before them stay words.
        $query = $this->parse('jkt customer: shifat style: 34');
        $this->assertSame(['customer' => 'shifat', 'style' => '34'], $query->fields);
        $this->assertSame(['jkt'], $query->terms);

        // A field's name later on, without a colon, names its list.
        $query = $this->parse('blue style');
        $this->assertSame([], $query->fields);
        $this->assertSame('orders', $query->only);
        $this->assertSame(['blue'], $query->terms);
    }

    public function test_a_sentence_is_read_for_what_it_asks(): void
    {
        foreach (['i am searching for supplier', 'show me the supplier list', 'Supplier', 'suppliers please', 'where is the supplier page?'] as $input) {
            $query = $this->parse($input);
            $this->assertSame('suppliers', $query->only, $input);
            $this->assertSame([], $query->terms, $input);
            $this->assertSame([], $query->fields, $input);
        }

        $this->assertSame(['style' => '34'], $this->parse('i am looking for style 34')->fields);
        $this->assertSame(12, $this->parse('where is order 12')->orderId);
        $this->assertSame(['customer' => 'shifat'], $this->parse('find customer named shifat')->fields);
        $this->assertSame(['customer' => 'shifat'], $this->parse('customer: of shifat')->fields);

        $query = $this->parse('can you show my orders for today please');
        $this->assertSame('orders', $query->only);
        $this->assertTrue($query->mine);
        $this->assertSame('2026-12-22', $query->date['from']);
        $this->assertSame([], $query->terms);

        // The word that named the list, for when it turns out to be part of a name.
        $query = $this->parse('blue mill co');
        $this->assertSame('fabric_mills', $query->only);
        $this->assertSame('mill', $query->onlyWord);
        $everywhere = $query->withoutOnly();
        $this->assertNull($everywhere->only);
        $this->assertSame(['blue', 'mill', 'co'], $everywhere->terms);
        $this->assertSame('blue mill co', $everywhere->phrase());
    }

    public function test_dates_day_first_in_the_local_time_zone(): void
    {
        foreach (['2026-12-22', '22/12/2026', '22-12-26', '22.12.2026', '22 Dec 2026', '22-Dec-2026', '22nd December', 'Dec 22', 'december 22, 2026', 'today', 'date: today'] as $input) {
            $query = $this->parse($input);
            $this->assertSame(['from' => '2026-12-22', 'to' => '2026-12-22', 'label' => '22 Dec 2026'], $query->date, $input);
            $this->assertSame([], $query->terms, $input);
        }

        $this->assertSame('2026-12-21', $this->parse('yesterday')->date['from']);
        $this->assertSame(['from' => '2026-12-01', 'to' => '2026-12-31', 'label' => 'Dec 2026'], $this->parse('Dec 2026')->date);
        $this->assertSame(['from' => '2026-11-01', 'to' => '2026-11-30', 'label' => 'Nov 2026'], $this->parse('last month')->date);

        // Two dates: the range between them; the joining words are not searched.
        $query = $this->parse('orders from 1 dec to 15 dec');
        $this->assertSame(['from' => '2026-12-01', 'to' => '2026-12-15', 'label' => '1 Dec 2026 to 15 Dec 2026'], $query->date);
        $this->assertSame('orders', $query->only);
        $this->assertSame([], $query->terms);

        // What only looks like a date stays a word; a month needs a day or year beside it.
        $this->assertNull($this->parse('31/02/2026')->date);
        $this->assertSame(['31/02/2026'], $this->parse('31/02/2026')->terms);
        $this->assertSame(['marina', '5'], $this->parse('marina 5')->terms);
    }

    public function test_where_orders_stand(): void
    {
        $this->assertSame(['sourcing_incomplete'], $this->parse('missing sourcing')->statuses);
        $this->assertSame(['awaiting_approval'], $this->parse('Pending Approval')->statuses);
        $this->assertSame(['unapproved'], $this->parse('not approved')->statuses);
        // A status starting with a filler word is kept whole.
        $this->assertSame(['in_progress'], $this->parse('in progress')->statuses);
        $this->assertSame(['in_progress'], $this->parse('show me orders that are in progress')->statuses);
        $this->assertSame(['approved'], $this->parse('approved')->statuses);
        $this->assertSame(['cad_pending'], $this->parse('status: cad pending')->statuses);

        $query = $this->parse('jkt approved sample pending');
        $this->assertSame(['approved', 'sample_pending'], $query->statuses);
        $this->assertSame(['jkt'], $query->terms);
    }

    public function test_emails_lists_and_your_own(): void
    {
        $query = $this->parse('sales@alpha.test');
        $this->assertSame(['sales@alpha.test'], $query->emails);
        $this->assertSame([], $query->terms);
        $this->assertSame(['@ykk.com'], $this->parse('@ykk.com')->emails);
        $this->assertSame(['x@y.com'], $this->parse('email: x@y.com')->emails);

        $query = $this->parse('my orders');
        $this->assertTrue($query->mine);
        $this->assertSame('orders', $query->only);

        $query = $this->parse('suppliers zipper');
        $this->assertSame('suppliers', $query->only);
        $this->assertSame(['zipper'], $query->terms);
        $this->assertSame('fabric_mills', $this->parse('mills')->only);
    }

    public function test_words(): void
    {
        $query = $this->parse('"Shifat E Rasul"  jkt, the 34');
        $this->assertSame(['Shifat E Rasul', 'jkt', '34'], $query->terms);
        $this->assertSame('Shifat E Rasul jkt 34', $query->phrase());
        $this->assertSame(['50%'], $this->parse('50%')->terms);

        $this->assertTrue($this->parse('   ')->isEmpty());
        $this->assertTrue($this->parse('- ,')->isEmpty());
    }

    public function test_it_says_how_it_read_the_input(): void
    {
        $this->assertSame([
            ['type' => 'kind', 'label' => 'Only', 'value' => 'Orders', 'key' => 'orders'],
            ['type' => 'mine', 'label' => 'Yours', 'value' => 'Created or sent by you'],
            ['type' => 'date', 'label' => 'Date', 'value' => '22 Dec 2026'],
            ['type' => 'status', 'label' => 'Status', 'value' => 'Missing sourcing'],
            ['type' => 'text', 'label' => 'Word', 'value' => 'jkt'],
        ], $this->parse('my orders jkt missing sourcing today')->understood());

        $this->assertSame([
            ['type' => 'order', 'label' => 'Order', 'value' => '#7'],
        ], $this->parse('#7')->understood());

        $this->assertSame([
            ['type' => 'field', 'label' => 'Customer', 'value' => 'H&M'],
            ['type' => 'email', 'label' => 'Email', 'value' => 'a@b.com'],
            ['type' => 'text', 'label' => 'Words', 'value' => 'blue + jkt'],
        ], $this->parse('blue jkt a@b.com customer: H&M')->understood());
    }
}
