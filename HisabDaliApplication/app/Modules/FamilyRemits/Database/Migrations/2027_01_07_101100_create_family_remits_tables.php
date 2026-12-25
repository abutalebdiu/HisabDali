<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M53.04 Money sent from abroad to a family (batch 33). The taka stands in the
 * books (an income on 4070); family_remits says of that entry who sent it (a
 * member or a party) and keeps the rest encrypted (data_enc: country, way,
 * foreign sum, fee, incentive, what it is for). family_remit_uses: which part
 * of an outgoing entry was paid from which money. Whether one of them counts
 * is read from the vouchers: a reversed one counts nowhere.
 *
 * Added by hand (batch 33).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('family_remits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('member_id')->nullable()->constrained('family_members')->nullOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->text('data_enc')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('family_remit_uses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('remit_id')->constrained('family_remits')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->bigInteger('paisa');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['remit_id', 'voucher_id']);
            $table->index('voucher_id');
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE family_remits ADD CONSTRAINT family_remits_one_sender_check CHECK (member_id IS NULL OR party_id IS NULL)');
            DB::statement('ALTER TABLE family_remit_uses ADD CONSTRAINT family_remit_uses_paisa_check CHECK (paisa > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('family_remit_uses');
        Schema::dropIfExists('family_remits');
    }
};
