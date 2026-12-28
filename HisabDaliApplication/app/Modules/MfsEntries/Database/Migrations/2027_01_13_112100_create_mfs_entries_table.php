<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M65.02 What an agent did at his counter: cash in, cash out and recharge, one
 * by one or the total of a time, each with one voucher mfs_entry. Nothing of a
 * customer: no name, no number, no transaction id, and no column for words.
 * Every sum is in paisa. Written by hand (batch 39).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mfs_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('float_id')->constrained('mfs_floats')->restrictOnDelete();
            $table->string('kind', 10);
            // What came into or left the float or the recharge balance.
            $table->bigInteger('amount_paisa');
            // Recharge: what the customer paid, when it was not the same (a pack of minutes).
            $table->bigInteger('taken_paisa')->nullable();
            // How many transactions this is the total of.
            $table->unsignedInteger('n')->default(1);
            // All that was earned at once: by the rate, and what was taken above the balance.
            $table->bigInteger('commission_paisa')->default(0);
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->date('day');
            $table->timestampTz('entered_at');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('undone_at')->nullable();
            $table->uuid('form_key');
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day', 'kind']);
            $table->index(['float_id', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE mfs_entries ADD CONSTRAINT mfs_entries_kind_check CHECK (kind IN ('in', 'out', 'recharge'))");
            DB::statement('ALTER TABLE mfs_entries ADD CONSTRAINT mfs_entries_amount_check CHECK (amount_paisa > 0 AND n > 0 AND commission_paisa >= 0 AND (taken_paisa IS NULL OR taken_paisa > amount_paisa))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mfs_entries');
    }
};
