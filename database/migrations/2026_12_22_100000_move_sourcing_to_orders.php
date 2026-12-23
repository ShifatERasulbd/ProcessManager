<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The fabric mill, down and zipper suppliers and their prices (the green
 * columns of the costing sheet) are the merchandiser's, filled in once the
 * order is created; CAD gives only the fabric consumption. They move from
 * cad_entries to each order (one style), with the values saved on CAD
 * entries so far. Prices are in US dollars with 4 decimals, as before.
 *
 * A mill or supplier deleted from its list is cleared from the orders naming
 * it; the Fabric Mill and Supplier pages refuse that while an order that is
 * not deleted names it.
 */
return new class extends Migration
{
    private const COLUMNS = ['fabric_mill_id', 'fabric_price', 'down_supplier_id', 'down_price', 'zipper_supplier_id', 'zipper_price'];

    public function up(): void
    {
        // Read before the tables change: on SQLite, altering orders rebuilds it, which can take the CAD entries with it.
        $values = $this->read('cad_entries', 'order_id');

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('fabric_mill_id')->nullable()->after('composition')->constrained('fabric_mills')->nullOnDelete();
            $table->decimal('fabric_price', 12, 4)->nullable()->after('fabric_mill_id');
            $table->foreignId('down_supplier_id')->nullable()->after('fabric_price')->constrained('suppliers')->nullOnDelete();
            $table->decimal('down_price', 12, 4)->nullable()->after('down_supplier_id');
            $table->foreignId('zipper_supplier_id')->nullable()->after('down_price')->constrained('suppliers')->nullOnDelete();
            $table->decimal('zipper_price', 12, 4)->nullable()->after('zipper_supplier_id');
        });

        $this->write($values, 'orders', 'id');

        Schema::table('cad_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fabric_mill_id');
            $table->dropConstrainedForeignId('down_supplier_id');
            $table->dropConstrainedForeignId('zipper_supplier_id');
            $table->dropColumn(['fabric_price', 'down_price', 'zipper_price']);
        });
    }

    /** Back to the CAD entries; the values of orders without one are lost. */
    public function down(): void
    {
        $values = $this->read('orders', 'id');

        Schema::table('cad_entries', function (Blueprint $table) {
            $table->foreignId('fabric_mill_id')->nullable()->after('fabric_consumption_unit')->constrained('fabric_mills')->nullOnDelete();
            $table->decimal('fabric_price', 12, 4)->nullable()->after('fabric_mill_id');
            $table->foreignId('down_supplier_id')->nullable()->after('fabric_price')->constrained('suppliers')->nullOnDelete();
            $table->decimal('down_price', 12, 4)->nullable()->after('down_supplier_id');
            $table->foreignId('zipper_supplier_id')->nullable()->after('down_price')->constrained('suppliers')->nullOnDelete();
            $table->decimal('zipper_price', 12, 4)->nullable()->after('zipper_supplier_id');
        });

        $this->write($values, 'cad_entries', 'order_id');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fabric_mill_id');
            $table->dropConstrainedForeignId('down_supplier_id');
            $table->dropConstrainedForeignId('zipper_supplier_id');
            $table->dropColumn(['fabric_price', 'down_price', 'zipper_price']);
        });
    }

    /**
     * The values of the rows of $table that have any, by order id ($key):
     * [orderId => [column => value]], without the empty ones.
     *
     * @return array<int, array<string, mixed>>
     */
    private function read(string $table, string $key): array
    {
        return DB::table($table)
            ->where(function ($query) {
                foreach (self::COLUMNS as $column) {
                    $query->orWhereNotNull($column);
                }
            })
            ->orderBy($key)
            ->get([$key, ...self::COLUMNS])
            ->mapWithKeys(fn ($row) => [
                $row->{$key} => array_filter(
                    array_intersect_key((array) $row, array_flip(self::COLUMNS)),
                    fn ($value) => $value !== null,
                ),
            ])
            ->all();
    }

    /** Puts the values read onto the rows of $table with the same order id ($key). */
    private function write(array $values, string $table, string $key): void
    {
        foreach ($values as $orderId => $row) {
            DB::table($table)->where($key, $orderId)->update($row);
        }
    }
};
