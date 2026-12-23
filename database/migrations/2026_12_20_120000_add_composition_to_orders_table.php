<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The fabric composition of each order (style), as typed, such as
 * "Shell: 100% Nylon, Filling: 90% duck down 10% feather". Null when not entered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('composition', 500)->nullable()->after('order_qty');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('composition');
        });
    }
};
