<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The receive from IE date is now the day the SMV & CM are both saved, and
 * no longer entered. Procedures that have both but no receive date get the
 * day they were last saved, in config app.local_timezone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $timezone = config('app.local_timezone', 'Asia/Dhaka');

        DB::table('ie_technicals')
            ->whereNull('ie_receive_date')
            ->whereNotNull('smv')
            ->whereNotNull('cm')
            ->orderBy('id')
            ->get(['id', 'updated_at', 'created_at'])
            ->each(fn (object $row) => DB::table('ie_technicals')->where('id', $row->id)->update([
                'ie_receive_date' => CarbonImmutable::parse($row->updated_at ?? $row->created_at ?? 'now', 'UTC')
                    ->setTimezone($timezone)
                    ->toDateString(),
            ]));
    }

    /** The dates filled in cannot be told apart from those entered, so they stay. */
    public function down(): void
    {
    }
};
