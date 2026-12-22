<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M32.07 AI credit of a business (one row per business) and its credit book.
 * Added by hand, on the pattern of sms_wallets (M22.07).
 *
 * Credit is counted in whole credits, never in money: it is only for
 * HisabDali's own AI drafts, is not given back as money and cannot go to
 * another business (Plan/01 M32, gate G6). It changes only through
 * App\Modules\AiCredits\Support\AiCreditWallet, each change with one entry
 * that keeps the balance after it. The balance can never go below 0. Entries
 * are only added: on PostgreSQL a trigger refuses a change or a delete.
 *
 * gives_back_id: the "use" entry whose credit came back because the AI call
 * failed; unique, so one failure is never paid back twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_credit_wallets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->unique()->constrained()->restrictOnDelete();
            $table->integer('balance')->default(0);
            // null, low or empty: the last notice sent, one per crossing.
            $table->string('alert_level', 5)->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_credit_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            // Credits added (above 0) or taken (below 0).
            $table->integer('change');
            // buy, use, give_back, grant, correction, pack_cancel
            $table->string('reason', 12);
            // The AI feature a "use" or "give_back" is for, such as entry_draft.
            $table->string('feature', 40)->nullable();
            // The order or grant behind it (getMorphClass() and key).
            $table->string('ref_type', 120)->nullable();
            $table->string('ref_id', 40)->nullable();
            $table->uuid('gives_back_id')->nullable()->unique();
            $table->integer('balance_after');
            $table->string('note', 200)->nullable();
            // users.id, no foreign key: an entry is never changed, not even when a user goes.
            $table->uuid('created_by')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['business_id', 'created_at']);
            $table->index(['business_id', 'reason', 'created_at']);
            $table->index(['ref_type', 'ref_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ai_credit_wallets ADD CONSTRAINT ai_credit_wallets_balance_check CHECK (balance >= 0)');
            DB::statement("ALTER TABLE ai_credit_wallets ADD CONSTRAINT ai_credit_wallets_alert_check CHECK (alert_level IS NULL OR alert_level IN ('low', 'empty'))");
            DB::statement("ALTER TABLE ai_credit_entries ADD CONSTRAINT ai_credit_entries_reason_check CHECK (reason IN ('buy', 'use', 'give_back', 'grant', 'correction', 'pack_cancel'))");
            DB::statement('ALTER TABLE ai_credit_entries ADD CONSTRAINT ai_credit_entries_change_check CHECK (change <> 0 AND balance_after >= 0)');
            DB::statement("ALTER TABLE ai_credit_entries ADD CONSTRAINT ai_credit_entries_sign_check CHECK (CASE WHEN reason IN ('use', 'pack_cancel') THEN change < 0 WHEN reason = 'correction' THEN TRUE ELSE change > 0 END)");
            DB::statement("ALTER TABLE ai_credit_entries ADD CONSTRAINT ai_credit_entries_give_back_check CHECK ((reason = 'give_back') = (gives_back_id IS NOT NULL))");
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION ai_credit_entries_are_final() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'AI credit entries cannot be changed or deleted; add a correction instead';
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER ai_credit_entries_final BEFORE UPDATE OR DELETE ON ai_credit_entries
                    FOR EACH ROW EXECUTE FUNCTION ai_credit_entries_are_final();
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP TRIGGER IF EXISTS ai_credit_entries_final ON ai_credit_entries; DROP FUNCTION IF EXISTS ai_credit_entries_are_final();');
        }

        Schema::dropIfExists('ai_credit_entries');
        Schema::dropIfExists('ai_credit_wallets');
    }
};
