<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SMV & CM are now requested from IE when the order is created, and the
 * request date cannot be changed on the IE Technical page. Orders made
 * before get the same: those without a procedure get one, and a procedure
 * without a request date gets one. A request date already entered is kept.
 * The request date is the day the order was created, in config
 * app.local_timezone.
 */
return new class extends Migration
{
    public function up(): void
    {
        $timezone = config('app.local_timezone', 'Asia/Dhaka');
        $now = now();

        $requestDate = fn (?string $createdAt): string => CarbonImmutable::parse($createdAt ?? $now, 'UTC')
            ->setTimezone($timezone)
            ->toDateString();

        $orders = DB::table('orders')
            ->leftJoin('ie_technicals', 'ie_technicals.order_id', '=', 'orders.id')
            ->select('orders.id', 'orders.created_at', 'ie_technicals.id as ie_id', 'ie_technicals.ie_request_date')
            ->orderBy('orders.id')
            ->get();

        foreach ($orders as $order) {
            if ($order->ie_id === null) {
                DB::table('ie_technicals')->insert([
                    'order_id' => $order->id,
                    'ie_request_date' => $requestDate($order->created_at),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                continue;
            }

            if ($order->ie_request_date === null) {
                DB::table('ie_technicals')->where('id', $order->ie_id)->update(['ie_request_date' => $requestDate($order->created_at)]);
            }
        }
    }

    /** The dates filled in cannot be told apart from those entered, so they stay. */
    public function down(): void
    {
    }
};
