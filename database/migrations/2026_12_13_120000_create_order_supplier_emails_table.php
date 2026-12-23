<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per email an order was sent in, whether the mail server
     * accepted it or not. recipients holds the To addresses as
     * [{email, name, supplier_id}], with the supplier's name copied so the
     * record stays readable after the supplier changes or is deleted; cc holds
     * the Cc addresses.
     */
    public function up(): void
    {
        Schema::create('order_supplier_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->json('recipients');
            $table->json('cc')->nullable();
            $table->string('subject');
            $table->text('message');
            $table->json('attachments')->nullable();
            $table->string('status', 20);
            $table->string('message_id')->nullable();
            $table->text('error')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['order_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_supplier_emails');
    }
};
