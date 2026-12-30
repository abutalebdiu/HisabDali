<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M55.06 A cost that comes after the tenant was billed for the repair is
 * offered for a further charge, so each cost remembers its bill. Costs there
 * before the bill was last written count as on it; no sum changes. Added by
 * hand (batch 51).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rent_repair_costs', function (Blueprint $table) {
            $table->uuid('rent_bill_id')->nullable()->index(); // as on rent_repairs
        });

        DB::statement('UPDATE rent_repair_costs AS c SET rent_bill_id = r.rent_bill_id FROM rent_repairs r, rent_bills b
            WHERE r.id = c.repair_id AND b.id = r.rent_bill_id AND (c.created_at IS NULL OR c.created_at <= COALESCE(b.updated_at, b.created_at))');
    }

    public function down(): void
    {
        Schema::table('rent_repair_costs', function (Blueprint $table) {
            $table->dropColumn('rent_bill_id');
        });
    }
};
