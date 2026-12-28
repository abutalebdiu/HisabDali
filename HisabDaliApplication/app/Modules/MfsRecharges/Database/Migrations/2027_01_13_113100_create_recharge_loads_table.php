<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M65.04 Recharge balance that was bought, with its voucher recharge_load:
 * what was paid and what came. Whether it stands is read from the voucher.
 * What is sold is in mfs_entries (kind recharge). Written by hand (batch 39).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recharge_loads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('float_id')->constrained('mfs_floats')->restrictOnDelete();
            // Out of which cash, bank or float it was paid.
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->bigInteger('paid_paisa');
            $table->bigInteger('got_paisa');
            $table->date('day');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
            $table->index('float_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE recharge_loads ADD CONSTRAINT recharge_loads_check CHECK (paid_paisa > 0 AND got_paisa >= paid_paisa)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recharge_loads');
    }
};
