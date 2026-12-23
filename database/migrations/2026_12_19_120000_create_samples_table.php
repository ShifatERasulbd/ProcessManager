<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The sample sheet: for each order, at most one entry with whether a dev
     * sample is needed (and how many pieces), when the buyer wants it and
     * when it was submitted, its approval status, and the support needed.
     * "Delay or Advance" is not stored: Sample computes it from the dates.
     */
    public function up(): void
    {
        Schema::create('samples', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained()->cascadeOnDelete();

            $table->boolean('dev_sample_required');
            $table->unsignedInteger('dev_sample_qty')->nullable();

            $table->date('requested_date')->nullable();
            $table->date('submission_date')->nullable();

            $table->string('approval_status', 20)->default('pending');
            $table->string('approval_note', 500)->nullable();
            $table->text('support_required')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('samples');
    }
};
