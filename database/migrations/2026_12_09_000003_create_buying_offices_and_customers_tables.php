<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Buying offices and customers become their own tables, so they can be
     * picked from a list or added from the order form. Orders link to them by
     * id; any names already typed on orders are moved into the new tables.
     */
    public function up(): void
    {
        Schema::create('buying_offices', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // The list the order form offered before this table existed.
        $now = now();
        DB::table('buying_offices')->insertOrIgnore(array_map(
            fn (string $name) => ['name' => $name, 'created_at' => $now, 'updated_at' => $now],
            ['One Tex', 'Lefties', 'PFD', 'Europ Tex', 'Canary', 'Next', 'Just'],
        ));

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('buying_office_id')->nullable()->after('id')->constrained('buying_offices');
            $table->foreignId('customer_id')->nullable()->after('buying_office_id')->constrained('customers');
        });

        $this->moveNamesToTable('buying_office', 'buying_offices', 'buying_office_id', $now);
        $this->moveNamesToTable('customer_name', 'customers', 'customer_id', $now);

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['buying_office']);
            $table->dropColumn(['buying_office', 'customer_name']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('buying_office_id')->nullable(false)->change();
            $table->foreignId('customer_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('buying_office', 100)->nullable()->after('id')->index();
            $table->string('customer_name')->nullable()->after('buying_office');
        });

        DB::table('orders')->update([
            'buying_office' => DB::raw('(select name from buying_offices where buying_offices.id = orders.buying_office_id)'),
            'customer_name' => DB::raw('(select name from customers where customers.id = orders.customer_id)'),
        ]);

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('buying_office_id');
            $table->dropConstrainedForeignId('customer_id');
        });

        Schema::dropIfExists('customers');
        Schema::dropIfExists('buying_offices');
    }

    /** Copy each distinct name in orders.$column into $table, then point orders at it. */
    private function moveNamesToTable(string $column, string $table, string $foreignKey, $now): void
    {
        $squish = fn (?string $name) => trim(preg_replace('/\s+/u', ' ', (string) $name));

        // Raw name as typed on the order => cleaned-up name for the list.
        $names = DB::table('orders')->distinct()->pluck($column)
            ->mapWithKeys(fn ($raw) => [(string) $raw => $squish($raw) ?: 'Unknown']);

        DB::table($table)->insertOrIgnore($names->unique()->map(fn ($name) => [
            'name' => $name, 'created_at' => $now, 'updated_at' => $now,
        ])->values()->all());

        foreach ($names as $raw => $name) {
            // Names compare case-insensitively, so "lidl" links to "LIDL".
            $id = DB::table($table)->where('name', $name)->value('id');

            DB::table('orders')
                ->where(fn ($query) => $raw === ''
                    ? $query->whereNull($column)->orWhere($column, '')
                    : $query->where($column, $raw))
                ->update([$foreignKey => $id]);
        }
    }
};
