<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * orders.composition was briefly a JSON column. A database that added it then
 * kept MySQL/MariaDB's JSON check on it, which rejects typed text such as
 * "100% Nylon". This makes it the plain text column it should be, which drops
 * that check. Where it is already plain text, nothing changes. SQLite does
 * not check JSON, so it is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->string('composition', 500)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Nothing to undo: the column stays plain text, as its own migration makes it.
    }
};
