<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * IE Technical ends at the authorization from IE & Technical: the fabric
     * consumption from CAD is not part of it.
     */
    public function up(): void
    {
        Schema::table('ie_technicals', function (Blueprint $table) {
            $table->dropColumn(['cad_request_date', 'cad_deadline_days', 'cad_receive_date']);
        });
    }

    public function down(): void
    {
        Schema::table('ie_technicals', function (Blueprint $table) {
            $table->date('cad_request_date')->nullable()->after('authorized_by');
            $table->unsignedSmallInteger('cad_deadline_days')->nullable()->after('cad_request_date');
            $table->date('cad_receive_date')->nullable()->after('cad_deadline_days');
        });
    }
};
