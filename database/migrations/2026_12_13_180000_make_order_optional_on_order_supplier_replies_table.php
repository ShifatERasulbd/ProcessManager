<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every email that reaches the company mailbox is kept now, not only
     * replies to supplier emails: one that answers no order email has no
     * order, and shows under "Other" in the Inbox.
     */
    public function up(): void
    {
        Schema::table('order_supplier_replies', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('order_supplier_replies')->whereNull('order_id')->delete();

        Schema::table('order_supplier_replies', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable(false)->change();
        });
    }
};
