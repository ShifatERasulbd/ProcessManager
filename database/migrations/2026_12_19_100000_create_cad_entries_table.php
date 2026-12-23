<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The CAD sheet: for each order, at most one entry with the fabric mill,
     * down supplier and zipper supplier (from the supplier list) and the price
     * each quoted, in US dollars.
     *
     * Prices keep 4 decimals: trims such as zippers cost fractions of a cent.
     * A supplier named on an entry cannot be deleted from the Suppliers page
     * (SupplierController checks); entries of deleted orders lose it instead.
     */
    public function up(): void
    {
        Schema::create('cad_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();

            $table->foreignId('fabric_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->decimal('fabric_price', 12, 4)->nullable();

            $table->foreignId('down_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->decimal('down_price', 12, 4)->nullable();

            $table->foreignId('zipper_supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->decimal('zipper_price', 12, 4)->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cad_entries');
    }
};
