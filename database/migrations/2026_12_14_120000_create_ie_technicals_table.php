<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The IE Technical procedure of each order, one row per order: SMV & CM
     * requested from and received back from IE, their authorization by IE &
     * Technical, and the fabric consumption requested from and received back
     * from CAD. "Delay or Advance" is not stored: IeTechnical computes it.
     *
     * The order form kept the two IE dates until now; they move here.
     */
    public function up(): void
    {
        Schema::create('ie_technicals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();

            // IE: SMV (minutes) and CM (USD a piece).
            $table->date('ie_request_date')->nullable();
            $table->date('ie_receive_date')->nullable();
            $table->decimal('smv', 8, 2)->nullable();
            $table->decimal('cm', 10, 2)->nullable();

            // Authorization from IE & Technical: when, and who entered it.
            $table->date('authorized_on')->nullable();
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();

            // CAD: fabric consumption.
            $table->date('cad_request_date')->nullable();
            $table->date('cad_receive_date')->nullable();

            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('orders')
            ->where(fn ($query) => $query->whereNotNull('ie_request_date')->orWhereNotNull('ie_receive_date'))
            ->orderBy('id')
            ->chunkById(200, function ($orders) {
                DB::table('ie_technicals')->insert($orders->map(fn ($order) => [
                    'order_id' => $order->id,
                    'ie_request_date' => $order->ie_request_date,
                    'ie_receive_date' => $order->ie_receive_date,
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all());
            });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['ie_request_date', 'ie_receive_date']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->date('ie_request_date')->nullable()->after('costing_submission_date');
            $table->date('ie_receive_date')->nullable()->after('ie_request_date');
        });

        DB::table('ie_technicals')->orderBy('id')->chunkById(200, function ($rows) {
            foreach ($rows as $row) {
                DB::table('orders')->where('id', $row->order_id)->update([
                    'ie_request_date' => $row->ie_request_date,
                    'ie_receive_date' => $row->ie_receive_date,
                ]);
            }
        });

        Schema::dropIfExists('ie_technicals');
    }
};
