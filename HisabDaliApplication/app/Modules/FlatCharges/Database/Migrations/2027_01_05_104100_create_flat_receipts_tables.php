<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M50.02 Money taken from a flat in one go (batch 31): one receipt, and the
 * vouchers behind it (one for each fund it went into). What a flat owes is no
 * column anywhere: it is worked out from the regular dues and the ledger, and
 * the sums of a receipt are read from its vouchers. Kept here is only what
 * those cannot tell: which vouchers belong together, and the fine that was
 * asked for. Added by hand; written by App\Modules\FlatCharges only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flat_receipts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('flats', 'asset_id')->restrictOnDelete();
            // Who paid; empty when no owner is written yet.
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->date('day');
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            // The fine that was proposed, up to which unpaid month, and why less was taken.
            $table->bigInteger('fine_asked_paisa')->default(0);
            $table->date('fined_until')->nullable();
            $table->string('fine_why', 200)->nullable();
            $table->string('note', 150)->nullable();
            // One form (a sheet of many flats has one) does it once for a flat.
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key', 'asset_id']);
            $table->index(['asset_id', 'day']);
            $table->index(['business_id', 'day']);
        });

        Schema::create('flat_receipt_vouchers', function (Blueprint $table) {
            $table->foreignUuid('voucher_id')->primary()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('receipt_id')->constrained('flat_receipts')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->index('receipt_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flat_receipt_vouchers');
        Schema::dropIfExists('flat_receipts');
    }
};
