<?php

namespace Tests\Concerns;

use App\Models\FabricMill;
use App\Models\Order;
use App\Models\Supplier;
use App\Models\SupplierCategory;

/**
 * An order's sourcing filled in: the merchandiser's last step before the
 * order may be approved (Order::scopeReadyForApproval).
 */
trait CompletesSourcing
{
    /** Every sourcing value, with a fabric mill and down and zipper suppliers made for them. */
    protected function sourcingValues(): array
    {
        return [
            'fabric_mill_id' => FabricMill::query()->firstOrCreate(['name' => 'Blue River Textiles'])->id,
            'fabric_price' => '2.35',
            'down_supplier_id' => $this->supplierIn('Allied Feather', 'Down')->id,
            'down_price' => '4.1',
            'zipper_supplier_id' => $this->supplierIn('YKK Bangladesh', 'Zipper')->id,
            'zipper_price' => '0.0125',
            'fob_price' => '18.75',
        ];
    }

    protected function completeSourcing(Order $order): Order
    {
        $order->forceFill($this->sourcingValues())->save();

        return $order;
    }

    private function supplierIn(string $name, string $category): Supplier
    {
        return Supplier::query()->firstOrCreate(
            ['name' => $name],
            ['supplier_category_id' => SupplierCategory::query()->firstOrCreate(['name' => $category])->id],
        );
    }
}
