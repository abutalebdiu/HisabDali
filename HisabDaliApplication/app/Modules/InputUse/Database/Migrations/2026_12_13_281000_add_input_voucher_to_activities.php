<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M06.03 The input_use voucher of an activity (FR-M06.03-02, FR-M41.02-03:
 * an activity has at most one). Added by hand (batch 8). The SRS links the
 * voucher to the activity with vouchers.activity_id; the vouchers table is
 * shared, so the link is kept on the activity instead (and the activity id
 * in vouchers.meta.activity_id). It points to the last voucher made, which
 * may since be reversed (activity cancelled, or all inputs removed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->foreignUuid('input_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->index(['input_voucher_id']);
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('input_voucher_id');
        });
    }
};
