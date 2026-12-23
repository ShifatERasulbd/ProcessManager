<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * UserController and AuthController write company_name and phone_number,
     * but no earlier migration created them. Databases imported from
     * database.sql already have them, so each column is added only if missing.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'company_name')) {
                $table->string('company_name')->nullable()->after('name');
            }

            if (! Schema::hasColumn('users', 'phone_number')) {
                $table->string('phone_number', 30)->nullable()->after('company_name');
            }
        });
    }

    /**
     * No-op: on databases where these columns predate this migration,
     * dropping them would delete real data.
     */
    public function down(): void
    {
        //
    }
};
