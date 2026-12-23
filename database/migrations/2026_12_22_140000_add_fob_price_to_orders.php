<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The "Submitted FOB Price" of the costing sheet: the price per piece, in US
 * dollars, the merchandiser submitted for the style. It is part of the
 * order's sourcing (Order::SOURCING_COLUMNS), after the zipper price.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('fob_price', 12, 4)->nullable()->after('zipper_price');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('fob_price');
        });
    }
};
