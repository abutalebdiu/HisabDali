<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M49.05 How an association shares the profit of a closed year. Added by hand (batch 31).
 *
 * coop_profit_shares: one year. While it is a draft only the rules stand in
 * it (what is kept back, how the rest is shared); every sum is worked out
 * from the closing of the year and the books. When it is written in the
 * books the sums are frozen. Taken back it stays as undone, and a new draft
 * with the same rules begins.
 *
 * coop_profit_parts: one member. In a draft only those whose part was
 * changed by hand, with the reason; once written, everybody with what the
 * part was worked out from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coop_profit_shares', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('year_name', 10);
            $table->string('state', 10)->default('draft');
            $table->foreignUuid('year_close_id')->nullable()->constrained('year_closes')->restrictOnDelete();
            // reserve, bad, dev, other, losses => {how: percent (hundredths) or sum (paisa), value}
            $table->jsonb('keep')->default('{}');
            $table->string('other_name', 80)->nullable();
            // shares, savings, both, equal; the shares by months held or as they stood on the last day; of both: how much by shares, in hundredths of a percent.
            $table->string('way', 10)->nullable();
            $table->string('shares_by', 10)->default('months');
            $table->unsignedInteger('shares_bp')->nullable();
            // Paisa, set when it is written in the books.
            foreach (['profit', 'reserve', 'bad', 'dev', 'other', 'losses', 'members'] as $sum) {
                $table->bigInteger($sum.'_paisa')->default(0);
            }
            $table->unsignedInteger('people')->default(0);
            $table->date('decided_on')->nullable();
            // A meeting of M49.06; no key of the database, that table is of another part.
            $table->uuid('meeting_id')->nullable();
            $table->string('decided_words', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('booked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('booked_at')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'starts_on']);
        });

        Schema::create('coop_profit_parts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('share_id')->constrained('coop_profit_shares')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            // Changed by hand: a sum of its own (0 = left out), why and by whom.
            $table->bigInteger('set_paisa')->nullable();
            $table->string('why', 200)->nullable();
            $table->foreignUuid('changed_by')->nullable()->constrained('users')->nullOnDelete();
            // What it was worked out from, and the part. Written with the voucher.
            $table->unsignedInteger('shares')->default(0);
            $table->unsignedInteger('share_months')->default(0);
            $table->bigInteger('saving_paisa')->default(0);
            $table->bigInteger('by_shares_paisa')->default(0);
            $table->bigInteger('by_savings_paisa')->default(0);
            $table->bigInteger('paisa')->default(0);
            $table->timestamps();
            $table->unique(['share_id', 'party_id']);
            $table->index('party_id');
        });

        // A year is shared once at a time.
        DB::statement("CREATE UNIQUE INDEX coop_profit_shares_one ON coop_profit_shares (business_id, starts_on) WHERE state <> 'undone'");
        DB::statement("ALTER TABLE coop_profit_shares ADD CONSTRAINT coop_profit_shares_state_check CHECK (state IN ('draft', 'booked', 'undone') AND (state = 'draft' OR (year_close_id IS NOT NULL AND decided_on > ends_on AND profit_paisa > 0 AND profit_paisa = reserve_paisa + bad_paisa + dev_paisa + other_paisa + losses_paisa + members_paisa)))");
        DB::statement("ALTER TABLE coop_profit_shares ADD CONSTRAINT coop_profit_shares_way_check CHECK ((way IS NULL OR way IN ('shares', 'savings', 'both', 'equal')) AND shares_by IN ('months', 'end') AND (way IS DISTINCT FROM 'both' OR shares_bp BETWEEN 1 AND 9999))");
        DB::statement('ALTER TABLE coop_profit_parts ADD CONSTRAINT coop_profit_parts_sum_check CHECK (paisa >= 0 AND (set_paisa IS NULL OR (set_paisa >= 0 AND why IS NOT NULL)))');
    }

    public function down(): void
    {
        Schema::dropIfExists('coop_profit_parts');
        Schema::dropIfExists('coop_profit_shares');
    }
};
