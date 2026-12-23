<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Emails to suppliers now go out from the signed-in user's address and
     * always Bcc the company mailbox, so each record keeps who it was from
     * and who was blind-copied.
     */
    public function up(): void
    {
        Schema::table('order_supplier_emails', function (Blueprint $table) {
            $table->string('from_address')->nullable()->after('order_id');
            $table->json('bcc')->nullable()->after('cc');
        });
    }

    public function down(): void
    {
        Schema::table('order_supplier_emails', function (Blueprint $table) {
            $table->dropColumn(['from_address', 'bcc']);
        });
    }
};
