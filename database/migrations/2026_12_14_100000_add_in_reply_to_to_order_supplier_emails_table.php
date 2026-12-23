<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Emails in the Inbox can be answered from the Email page. The answer is
     * kept with the sent emails, with the Inbox email it answers
     * (in_reply_to_id). Mail that is about no order gets an answer about no
     * order, so order_id may be empty.
     */
    public function up(): void
    {
        Schema::table('order_supplier_emails', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->change();
            $table->foreignId('in_reply_to_id')->nullable()->after('order_id')
                ->constrained('order_supplier_replies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        DB::table('order_supplier_emails')->whereNull('order_id')->delete();

        Schema::table('order_supplier_emails', function (Blueprint $table) {
            $table->dropConstrainedForeignId('in_reply_to_id');
            $table->foreignId('order_id')->nullable(false)->change();
        });
    }
};
