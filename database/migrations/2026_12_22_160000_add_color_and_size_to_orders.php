<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The colors and sizes of each order (style), as the merchandiser types them,
 * such as "Black, Navy, Olive" and "S, M, L, XL". Null when not entered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('color', 255)->nullable()->after('item_received');
            $table->string('size', 255)->nullable()->after('color');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['color', 'size']);
        });
    }
};
