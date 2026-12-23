<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The contact person's designation at the buying office, such as "Merchandising Manager". Optional. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buying_offices', function (Blueprint $table) {
            $table->string('contact_designation')->nullable()->after('contact_person');
        });
    }

    public function down(): void
    {
        Schema::table('buying_offices', function (Blueprint $table) {
            $table->dropColumn('contact_designation');
        });
    }
};
