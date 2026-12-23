<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Links the styles of one order: the Create Order form saves each style as an
 * order of its own, and all of them get the same batch_id. Null for orders
 * saved alone before this column existed.
 *
 * Styles already saved together by the form are linked here: they have the
 * same creator, buying office, customer and inquiry date, and were saved in
 * the same second.
 */
return new class extends Migration
{
    private const SAVED_TOGETHER = ['created_by', 'buying_office_id', 'customer_id', 'inquiry_date', 'created_at'];

    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->uuid('batch_id')->nullable()->after('id')->index();
        });

        $groups = DB::table('orders')
            ->select(self::SAVED_TOGETHER)
            ->groupBy(self::SAVED_TOGETHER)
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($groups as $group) {
            $query = DB::table('orders')->whereNull('batch_id');

            foreach (self::SAVED_TOGETHER as $column) {
                $group->{$column} === null
                    ? $query->whereNull($column)
                    : $query->where($column, $group->{$column});
            }

            $query->update(['batch_id' => (string) Str::uuid()]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['batch_id']);
            $table->dropColumn('batch_id');
        });
    }
};
