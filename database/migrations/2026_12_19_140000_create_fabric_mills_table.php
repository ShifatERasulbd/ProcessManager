<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Fabric mills get their own list (managed on the Fabric Mill page), and
     * the CAD sheet's "Fabric Mill Name" picks from it instead of from the
     * supplier list. A mill already picked from the supplier list is copied
     * into the new list, with its contact details, and stays on its entries.
     */
    public function up(): void
    {
        Schema::create('fabric_mills', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('contact_person')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 50)->nullable();
            $table->text('address')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('cad_entries', function (Blueprint $table) {
            $table->foreignId('fabric_mill_id')->nullable()->after('order_id')->constrained('fabric_mills')->nullOnDelete();
        });

        $supplierIds = DB::table('cad_entries')->whereNotNull('fabric_supplier_id')->distinct()->pluck('fabric_supplier_id');

        foreach (DB::table('suppliers')->whereIn('id', $supplierIds)->get() as $supplier) {
            $millId = DB::table('fabric_mills')->where('name', $supplier->name)->value('id')
                ?? DB::table('fabric_mills')->insertGetId([
                    'name' => $supplier->name,
                    'contact_person' => $supplier->contact_person,
                    'email' => $supplier->email,
                    'phone' => $supplier->phone,
                    'address' => $supplier->address,
                    'created_by' => $supplier->created_by,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('cad_entries')->where('fabric_supplier_id', $supplier->id)->update(['fabric_mill_id' => $millId]);
        }

        Schema::table('cad_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fabric_supplier_id');
        });
    }

    public function down(): void
    {
        Schema::table('cad_entries', function (Blueprint $table) {
            $table->foreignId('fabric_supplier_id')->nullable()->after('order_id')->constrained('suppliers')->nullOnDelete();
        });

        $millIds = DB::table('cad_entries')->whereNotNull('fabric_mill_id')->distinct()->pluck('fabric_mill_id');

        foreach (DB::table('fabric_mills')->whereIn('id', $millIds)->get() as $mill) {
            $supplierId = DB::table('suppliers')->where('name', $mill->name)->value('id')
                ?? DB::table('suppliers')->insertGetId([
                    'name' => $mill->name,
                    'contact_person' => $mill->contact_person,
                    'email' => $mill->email,
                    'phone' => $mill->phone,
                    'address' => $mill->address,
                    'created_by' => $mill->created_by,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('cad_entries')->where('fabric_mill_id', $mill->id)->update(['fabric_supplier_id' => $supplierId]);
        }

        Schema::table('cad_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fabric_mill_id');
        });

        Schema::dropIfExists('fabric_mills');
    }
};
