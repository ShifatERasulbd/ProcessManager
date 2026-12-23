<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each order has its own IE and CAD deadline, set on the Deadline page,
     * in ie_technicals: ie_deadline_days (from the day the order is created
     * to the day IE sends SMV & CM back) and cad_deadline_days (from the day
     * IE & Technical authorize them to the day CAD has entered every supplier
     * and price). Null is the standard days in config
     * (ie_technical.ie_deadline_days, cad.deadline_days), so a deadline that
     * is the standard one is cleared. cad_entries.completed_at records when
     * the CAD entry was complete; complete entries get the time they were
     * last saved.
     */
    public function up(): void
    {
        Schema::table('ie_technicals', function (Blueprint $table) {
            $table->unsignedSmallInteger('cad_deadline_days')->nullable()->after('authorized_by');
        });

        Schema::table('cad_entries', function (Blueprint $table) {
            $table->timestamp('completed_at')->nullable()->after('zipper_price');
        });

        DB::table('ie_technicals')
            ->where('ie_deadline_days', (int) config('ie_technical.ie_deadline_days', 3))
            ->update(['ie_deadline_days' => null]);

        DB::table('cad_entries')
            ->whereNotNull('fabric_mill_id')->whereNotNull('fabric_price')
            ->whereNotNull('down_supplier_id')->whereNotNull('down_price')
            ->whereNotNull('zipper_supplier_id')->whereNotNull('zipper_price')
            ->update(['completed_at' => DB::raw('updated_at')]);
    }

    /** Cleared deadlines stay cleared: they are the standard days either way. */
    public function down(): void
    {
        Schema::table('cad_entries', function (Blueprint $table) {
            $table->dropColumn('completed_at');
        });

        Schema::table('ie_technicals', function (Blueprint $table) {
            $table->dropColumn('cad_deadline_days');
        });
    }
};
