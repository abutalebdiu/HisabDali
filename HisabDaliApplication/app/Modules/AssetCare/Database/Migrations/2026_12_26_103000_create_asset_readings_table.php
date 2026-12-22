<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M33.03 What the meter of an asset showed on a day: kilometres or hours.
 * "carried" is what earlier meters had run when the meter was changed, so
 * "total" (value + carried) never goes backwards. Written only by
 * App\Modules\AssetCare\Support\Readings. Added by hand (batch 21).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_readings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            // km or hour.
            $table->string('kind', 5);
            $table->date('read_on');
            $table->decimal('value', 12, 1);
            $table->decimal('carried', 14, 1)->default(0);
            $table->decimal('total', 14, 1);
            // A new meter was put in: it may show less than the old one.
            $table->boolean('new_meter')->default(false);
            $table->string('reason', 200)->nullable();
            // hand (the form), service (written with a service done), holder (given to somebody or taken back).
            $table->string('source', 10)->default('hand');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'read_on']);
            $table->index(['asset_id', 'kind', 'read_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE asset_readings ADD CONSTRAINT asset_readings_kind_check CHECK (kind IN ('km', 'hour') AND value >= 0 AND carried >= 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_readings');
    }
};
