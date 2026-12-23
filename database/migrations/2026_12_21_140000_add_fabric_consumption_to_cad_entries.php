<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * CAD gives each order's fabric consumption per piece, and that is all it
 * gives. The fabric mill, supplier and price columns are no longer CAD's;
 * they and their values are kept as they are. An entry is complete
 * (completed_at: when CAD's fabric consumption came in) once it has its
 * consumption, so the entries saved before are not.
 */
return new class extends Migration
{
    private const OLD_VALUES = ['fabric_mill_id', 'fabric_price', 'down_supplier_id', 'down_price', 'zipper_supplier_id', 'zipper_price'];

    public function up(): void
    {
        Schema::table('cad_entries', function (Blueprint $table) {
            // Up to 4 decimals, in the unit beside it ("yds" or "m") per piece.
            $table->decimal('fabric_consumption', 10, 4)->nullable()->after('order_id');
            $table->string('fabric_consumption_unit', 10)->nullable()->after('fabric_consumption');
        });

        DB::table('cad_entries')->whereNull('fabric_consumption')->update(['completed_at' => null]);
    }

    public function down(): void
    {
        Schema::table('cad_entries', function (Blueprint $table) {
            $table->dropColumn(['fabric_consumption', 'fabric_consumption_unit']);
        });

        // Complete again: entries with all six old values.
        $complete = DB::table('cad_entries')->whereNull('completed_at');
        foreach (self::OLD_VALUES as $column) {
            $complete->whereNotNull($column);
        }
        $complete->update(['completed_at' => DB::raw('updated_at')]);
    }
};
