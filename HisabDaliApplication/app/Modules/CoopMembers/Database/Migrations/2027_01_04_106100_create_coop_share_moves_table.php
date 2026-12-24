<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M49.01 The register of shares (batch 30): how many shares came to a member
 * or left, at what price, each beside its voucher. A row counts while its
 * voucher stands (vouchers.status posted). What was paid for the shares is
 * not here but in the ledger (3060, by party). Added by hand; written by
 * App\Modules\CoopMembers\Support\Shares only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coop_share_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            // buy (also a later payment: count 0), old (from the book before HisabDali), hand_out, hand_in, back
            $table->string('kind', 10);
            $table->date('on_day');
            $table->integer('count');
            // Of one share, when it was bought; empty when shares of different prices move together.
            $table->bigInteger('price_paisa')->nullable();
            // What the shares cost, paid or not yet.
            $table->bigInteger('value_paisa');
            $table->foreignUuid('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('other_party_id')->nullable()->constrained('parties')->nullOnDelete();
            // The consent of the committee for handing over or giving back.
            $table->date('approved_on')->nullable();
            $table->string('approved_words', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            // One row of a voucher for each member.
            $table->unique(['voucher_id', 'party_id']);
            $table->index(['business_id', 'party_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE coop_share_moves ADD CONSTRAINT coop_share_moves_side_check CHECK ((kind IN ('buy', 'old', 'hand_in') AND count >= 0 AND value_paisa >= 0) OR (kind IN ('hand_out', 'back') AND count < 0 AND value_paisa <= 0))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('coop_share_moves');
    }
};
