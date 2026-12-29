<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M71.02, M71.04 One sawing, one making for the showroom or one use on an order; what went in and came out stands on the lines of its voucher. Added by hand (batch 42). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('furniture_makes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 5);
            $table->date('day');
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->nullOnDelete();
            // The furniture that was made for the showroom.
            $table->foreignUuid('item_id')->nullable()->constrained('items')->restrictOnDelete();
            $table->string('words', 200)->nullable();
            $table->uuid('form_key');
            $table->string('state', 10)->default('done');
            $table->string('undo_reason', 300)->nullable();
            $table->timestampTz('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'kind', 'day']);
            $table->index('operation_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE furniture_makes ADD CONSTRAINT furniture_makes_kind_check CHECK (kind IN ('saw', 'show', 'use'))");
            DB::statement("ALTER TABLE furniture_makes ADD CONSTRAINT furniture_makes_state_check CHECK (state IN ('done', 'undone'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('furniture_makes');
    }
};
