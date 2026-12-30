<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.18 The lawyer's opinion, and the written answer that a licensed company
 * may keep money for private sellers, without which there is no safe deal
 * (batch 48), on the pattern of diag_referral_gates. One row that nobody shut
 * = open for the platform; no row = shut, which is how it starts. A row is
 * never deleted or changed, only shut with a reason. Written by
 * Support\SafeDealGates only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('safe_deal_gates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('lawyer', 150);
            $table->date('opinion_on');
            $table->string('words', 2000);
            // Who wrote that a licensed company may keep the money: Bangladesh Bank or the company; its number or date.
            $table->string('answer_from', 10);
            $table->string('answer_ref', 150);
            $table->foreignUuid('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('shut_at')->nullable();
            $table->foreignUuid('shut_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('shut_reason', 500)->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE safe_deal_gates ADD CONSTRAINT safe_deal_gates_shut_check CHECK ((shut_at IS NULL) = (shut_reason IS NULL) AND answer_from IN ('bank', 'company'))");
            DB::statement('CREATE UNIQUE INDEX safe_deal_gates_open_unique ON safe_deal_gates ((1)) WHERE shut_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('safe_deal_gates');
    }
};
