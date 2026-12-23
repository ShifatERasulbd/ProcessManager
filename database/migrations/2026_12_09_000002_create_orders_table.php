<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per buyer inquiry, following the MCD order sheet.
     * "Submission delay or advance" is not stored: Order computes it from the two costing dates.
     */
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('buying_office', 100)->index();
            $table->string('customer_name');
            $table->string('style', 100);
            $table->string('item_name');
            $table->json('item_received');
            $table->unsignedInteger('order_qty');
            $table->date('inquiry_date');
            $table->date('costing_requested_date');
            $table->date('costing_submission_date')->nullable();
            $table->date('ie_request_date')->nullable();
            $table->date('ie_receive_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
