<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The sample dates are set for the sample department, no longer entered: the
 * submission is requested the day CAD's fabric consumption comes in (read
 * from the CAD entry, so the requested date column goes), and submitted the
 * day the sample entry is first saved (submission_date, filled in here for
 * entries without one from the day they were added, in
 * config app.local_timezone).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('samples')->whereNull('submission_date')->orderBy('id')->each(function (object $sample) {
            DB::table('samples')->where('id', $sample->id)->update([
                'submission_date' => Carbon::parse($sample->created_at, 'UTC')
                    ->setTimezone(config('app.local_timezone'))
                    ->toDateString(),
            ]);
        });

        Schema::table('samples', function (Blueprint $table) {
            $table->dropColumn('requested_date');
        });
    }

    public function down(): void
    {
        Schema::table('samples', function (Blueprint $table) {
            $table->date('requested_date')->nullable()->after('dev_sample_qty');
        });
    }
};
