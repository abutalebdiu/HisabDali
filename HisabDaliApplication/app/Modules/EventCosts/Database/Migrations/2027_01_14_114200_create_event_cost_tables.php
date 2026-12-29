<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M68.04 What the vouchers of an event's costs cannot hold: things that were
 * hired and have to go back, and the list of what is to be bought. The costs
 * themselves are ordinary expense vouchers and vouchers event_use with the
 * operation of the booking. Added by hand (batch 40).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_hires', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('operation_id')->constrained('operations')->cascadeOnDelete();
            // The cost; the row counts as long as it stands.
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->string('what', 120);
            $table->decimal('qty', 12, 2)->nullable();
            $table->decimal('days', 6, 1)->nullable();
            $table->date('back_on')->nullable();
            $table->timestampTz('returned_at')->nullable();
            $table->foreignUuid('returned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('operation_id');
        });

        Schema::create('event_buy_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('operation_id')->constrained('operations')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('words', 80);
            // "৫০ কেজি", as it is said.
            $table->string('qty', 40)->nullable();
            $table->timestampTz('bought_at')->nullable();
            $table->foreignUuid('bought_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['operation_id', 'sort']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE event_hires ADD CONSTRAINT event_hires_check CHECK ((qty IS NULL OR qty > 0) AND (days IS NULL OR days > 0))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_buy_rows');
        Schema::dropIfExists('event_hires');
    }
};
