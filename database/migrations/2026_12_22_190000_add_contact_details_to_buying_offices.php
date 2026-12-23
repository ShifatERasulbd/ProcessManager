<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A buying office's address and the person to contact there, with their
 * email and phone. All optional: offices added from the order form have only
 * a name until someone fills these in on the Buying Office page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buying_offices', function (Blueprint $table) {
            $table->string('contact_person')->nullable()->after('name');
            $table->string('email')->nullable()->after('contact_person');
            $table->string('phone', 50)->nullable()->after('email');
            $table->text('address')->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('buying_offices', function (Blueprint $table) {
            $table->dropColumn(['contact_person', 'email', 'phone', 'address']);
        });
    }
};
