<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each order's own deadlines: the days IE has to send SMV & CM back, and
     * CAD the fabric consumption. Null means the default in
     * config/ie_technical.php.
     */
    public function up(): void
    {
        Schema::table('ie_technicals', function (Blueprint $table) {
            $table->unsignedSmallInteger('ie_deadline_days')->nullable()->after('ie_request_date');
            $table->unsignedSmallInteger('cad_deadline_days')->nullable()->after('cad_request_date');
        });
    }

    public function down(): void
    {
        Schema::table('ie_technicals', function (Blueprint $table) {
            $table->dropColumn(['ie_deadline_days', 'cad_deadline_days']);
        });
    }
};
