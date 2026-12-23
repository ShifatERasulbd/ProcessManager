<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The signature on the authorization from IE & Technical: an image on the
     * private disk, served only through IeTechnicalController::signature.
     */
    public function up(): void
    {
        Schema::table('ie_technicals', function (Blueprint $table) {
            $table->string('signature_path')->nullable()->after('authorized_by');
        });
    }

    public function down(): void
    {
        Schema::table('ie_technicals', function (Blueprint $table) {
            $table->dropColumn('signature_path');
        });
    }
};
