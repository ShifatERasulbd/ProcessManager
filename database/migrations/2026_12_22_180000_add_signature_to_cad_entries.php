<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CAD's authorization of its fabric consumption: the signature it is signed
 * with (a copy of the signer's account signature, on the private disk), who
 * signed it and when. All null until CAD signs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cad_entries', function (Blueprint $table) {
            $table->string('signature_path')->nullable()->after('completed_at');
            $table->foreignId('signed_by')->nullable()->after('signature_path')->constrained('users')->nullOnDelete();
            $table->timestamp('signed_at')->nullable()->after('signed_by');
        });
    }

    public function down(): void
    {
        Schema::table('cad_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('signed_by');
            $table->dropColumn(['signature_path', 'signed_at']);
        });
    }
};
