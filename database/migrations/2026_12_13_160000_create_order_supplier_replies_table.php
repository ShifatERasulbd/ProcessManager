<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The Message-ID header each supplier email goes out with. Replies name
        // it in In-Reply-To / References, which is how they are matched to it.
        // (message_id holds the id the mail server gave it, for its logs.)
        Schema::table('order_supplier_emails', function (Blueprint $table) {
            $table->string('internet_message_id')->nullable()->after('message_id')->index();
        });

        // Replies to supplier emails, read from the company mailbox.
        Schema::create('order_supplier_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_supplier_email_id')->nullable()->constrained()->nullOnDelete();
            // The reply's own Message-ID, so a message is only saved once.
            $table->string('internet_message_id')->unique();
            $table->string('from_address');
            $table->string('from_name')->nullable();
            $table->json('to')->nullable();
            $table->json('cc')->nullable();
            $table->string('subject');
            $table->longText('body');
            $table->json('attachments')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'received_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_supplier_replies');

        Schema::table('order_supplier_emails', function (Blueprint $table) {
            $table->dropIndex(['internet_message_id']);
            $table->dropColumn('internet_message_id');
        });
    }
};
