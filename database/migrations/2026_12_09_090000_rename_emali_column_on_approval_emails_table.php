<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The first version of create_approval_emails_table named the column
     * "emali". That migration is now fixed; this renames the column on
     * databases that already ran the old version. On a fresh database the
     * column is already "email" and nothing happens.
     */
    public function up(): void
    {
        if (Schema::hasColumn('approval_emails', 'emali')) {
            Schema::table('approval_emails', function (Blueprint $table) {
                $table->renameColumn('emali', 'email');
            });
        }
    }

    /**
     * Nothing to undo: the fixed create migration expects "email".
     */
    public function down(): void
    {
    }
};
