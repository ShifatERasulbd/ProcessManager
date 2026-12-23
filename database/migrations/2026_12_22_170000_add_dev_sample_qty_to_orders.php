<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How many pieces each order's (style's) dev sample needs, as the
 * merchandiser gives it when creating the order. The sample department's
 * entry starts from it. Orders that already have a sample entry take its
 * quantity; the others stay empty until their order is next edited.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('dev_sample_qty')->nullable()->after('order_qty');
        });

        DB::table('samples')
            ->whereNotNull('dev_sample_qty')
            ->orderBy('id')
            ->each(function (object $sample) {
                DB::table('orders')
                    ->where('id', $sample->order_id)
                    ->whereNull('dev_sample_qty')
                    ->update(['dev_sample_qty' => $sample->dev_sample_qty]);
            });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('dev_sample_qty');
        });
    }
};
