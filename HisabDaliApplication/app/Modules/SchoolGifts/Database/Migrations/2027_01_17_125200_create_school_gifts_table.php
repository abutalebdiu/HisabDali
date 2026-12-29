<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M73.05 Money given to a school or madrasa: one row beside one voucher
 * school_gift: the kind, and whether the paper says the name. Sum, day,
 * giver and fund are the voucher's, and only there. Written by
 * App\Modules\SchoolGifts\Support\Gifts only. Added by hand (batch 43).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_gifts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->string('kind', 10);
            $table->boolean('hide_name')->default(false);
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'kind']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE school_gifts ADD CONSTRAINT school_gifts_kind_check CHECK (kind IN ('gift', 'zakat', 'grant'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('school_gifts');
    }
};
