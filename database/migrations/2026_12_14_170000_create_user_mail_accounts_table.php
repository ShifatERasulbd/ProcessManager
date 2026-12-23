<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A user's own mailbox (SMTP account). When they have one, the emails they
 * send to suppliers go out through it, so they come from their own address.
 * The password is encrypted with the app key.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_mail_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('host');
            $table->unsignedSmallInteger('port');
            // 'ssl' (implicit TLS, usually port 465) or 'starttls' (usually 587).
            $table->string('security', 10);
            $table->string('username');
            $table->text('password');
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_mail_accounts');
    }
};
