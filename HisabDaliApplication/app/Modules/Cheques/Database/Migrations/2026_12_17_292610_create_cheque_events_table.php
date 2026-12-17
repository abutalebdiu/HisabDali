<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M13.15 History of a cheque: one row per step (made, edited, deposited,
 * cleared, bounced, returned, cancelled), with the date, the reason or
 * note, the voucher posted or reversed, and who did it. Rows are only
 * added, never changed. Written by hand (batch 9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cheque_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('cheque_id')->constrained('cheques')->cascadeOnDelete();
            $table->string('action', 20);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->date('on_date');
            $table->string('note', 250)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['cheque_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cheque_events');
    }
};
