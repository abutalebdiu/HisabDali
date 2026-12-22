<?php

use App\Modules\Vehicles\Support\RegNo;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M37.01 A vehicle is an asset (type vehicle); its kind and registration
 * number stay in the asset's own fields. Here: the searchable key of that
 * number next to it (assets.reg_key, one per active vehicle of a business),
 * and what only the vehicle pages keep. Old data can have the same number
 * twice: the later one is marked (reg_double) and shown, not refused.
 * Added by hand (batch 21).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->string('reg_key', 60)->nullable();
            $table->boolean('reg_double')->default(false);
        });

        // The id is the asset's own, so a vehicle written by mistake can still be deleted (AssetRegister::references).
        Schema::create('vehicle_details', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreign('id')->references('id')->on('assets')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('brand', 60)->nullable();
            $table->string('model', 60)->nullable();
            $table->smallInteger('made_year')->nullable();
            $table->string('colour', 40)->nullable();
            $table->string('fuel', 10)->nullable();
            // Only for people who may change vehicles.
            $table->string('engine_no', 40)->nullable();
            $table->string('chassis_no', 40)->nullable();
            $table->smallInteger('seats')->nullable();
            $table->integer('load_kg')->nullable();
            $table->string('route', 120)->nullable();
            $table->string('stand', 120)->nullable();
            $table->timestamps();

            $table->index('business_id');
        });

        $seen = [];

        foreach (DB::table('assets')->where('asset_type', 'vehicle')->orderBy('created_at')->orderBy('id')->get(['id', 'business_id', 'status', 'attributes']) as $row) {
            $key = RegNo::key((string) ((json_decode((string) $row->attributes, true) ?: [])['reg_no'] ?? ''));

            if ($key === null) {
                continue;
            }

            $double = $row->status === 'active' && isset($seen[$row->business_id][$key]);
            DB::table('assets')->where('id', $row->id)->update(['reg_key' => $key, 'reg_double' => $double]);

            if ($row->status === 'active') {
                $seen[$row->business_id][$key] = true;
            }
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX assets_reg_key_unique ON assets (business_id, reg_key) WHERE reg_key IS NOT NULL AND status = 'active' AND NOT reg_double");
            DB::statement("ALTER TABLE vehicle_details ADD CONSTRAINT vehicle_details_fuel_check CHECK (fuel IS NULL OR fuel IN ('cng', 'petrol', 'octane', 'diesel', 'battery', 'hybrid', 'none'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_details');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS assets_reg_key_unique');
        }

        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn(['reg_key', 'reg_double']));
    }
};
