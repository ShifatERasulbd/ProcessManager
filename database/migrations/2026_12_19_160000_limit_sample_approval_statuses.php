<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A sample's approval status is the buyer's decision: approved, rejected
     * or returned. Until the buyer decides it is blank, so "pending" and
     * "running", which only meant "no decision yet", become blank.
     */
    public function up(): void
    {
        Schema::table('samples', function (Blueprint $table) {
            $table->string('approval_status', 20)->nullable()->default(null)->change();
        });

        DB::table('samples')->whereIn('approval_status', ['pending', 'running'])->update(['approval_status' => null]);
    }

    /** Blank goes back to "pending"; "returned" is kept as it is. */
    public function down(): void
    {
        DB::table('samples')->whereNull('approval_status')->update(['approval_status' => 'pending']);

        Schema::table('samples', function (Blueprint $table) {
            $table->string('approval_status', 20)->default('pending')->nullable(false)->change();
        });
    }
};
