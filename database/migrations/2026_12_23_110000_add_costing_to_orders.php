<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The order's costing, filled in by the merchandiser: the freight and duty
 * costs, and any other costs as a list of { label, amount }, all in US
 * dollars. Null until entered.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('freight_cost', 12, 4)->nullable()->after('fob_price');
            $table->decimal('duty_cost', 12, 4)->nullable()->after('freight_cost');
            $table->json('other_costs')->nullable()->after('duty_cost');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['freight_cost', 'duty_cost', 'other_costs']);
        });
    }
};
