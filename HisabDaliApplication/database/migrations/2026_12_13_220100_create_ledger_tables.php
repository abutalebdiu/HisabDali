<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M13.01 / M13.11 The double-entry books (SRS R1 Part 1 §5.3 G
 * "ledger_entries", "ledger_lines"; Part 2b M13.11). Models
 * App\Models\JournalEntry and App\Models\JournalLine.
 *
 * Only App\Modules\Ledger\Support\Posting writes these tables (BR-POST-09).
 * Rows are never changed or deleted: a mistake is put right with a
 * reversal entry (BR-POST-03, FR-M13.11-13).
 *
 * Differences from the SRS table, decided for this build:
 *  - Money is whole paisa in bigint columns (৳12.50 = 1250), never a
 *    float; the SRS numeric(14,2) holds the same values.
 *  - source_type is the source model's morph name or a short key such as
 *    "manual_journal"; source_id is text so any source key fits.
 *  - event_key: one source may post more than one kind of event (for
 *    example "posted" and later "payment"); the "one original per source"
 *    rule of FR-M13.11-04 holds per (source, event_key).
 *  - asset_id, operation_id and branch_id have no foreign key yet: the
 *    assets (M33), operations (M41) and branches (M02) tables are not
 *    built. party_id points to parties (M10.01).
 *  - On PostgreSQL two triggers stand in for the database role grants of
 *    FR-M13.11-02 and the deferred balance check of BR-LED-01.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            $table->date('entry_date');
            // original, reversal or adjustment
            $table->string('entry_kind', 10);
            $table->string('source_type', 120);
            $table->string('source_id', 64);
            $table->string('event_key', 40)->default('posted');
            $table->uuid('voucher_id')->nullable();
            $table->uuid('reverses_entry_id')->nullable()->unique();
            $table->string('reason', 250)->nullable();
            // Σ debit = Σ credit of the lines, in paisa.
            $table->unsignedBigInteger('total');
            // e.g. "sale.v1"; never changes (FR-M13.11-15).
            $table->string('posting_rule', 40);
            $table->string('description', 250)->nullable();
            $table->boolean('posted_late')->default(false);
            $table->timestamp('posted_at')->useCurrent();
            $table->foreignUuid('posted_by')->nullable()->constrained('users')->restrictOnDelete();

            // One original (and so one reversal) per source and event (FR-M13.11-04).
            $table->unique(['business_id', 'source_type', 'source_id', 'event_key', 'entry_kind'], 'ledger_entries_source_unique');
            $table->index(['business_id', 'entry_date']);
        });

        Schema::table('ledger_entries', function (Blueprint $table) {
            $table->foreign('reverses_entry_id')->references('id')->on('ledger_entries')->restrictOnDelete();
        });

        Schema::create('ledger_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('entry_id')->constrained('ledger_entries')->restrictOnDelete();
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            $table->date('entry_date');
            $table->unsignedSmallInteger('line_no');
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            // Paisa. Exactly one side is above zero.
            $table->unsignedBigInteger('debit')->default(0);
            $table->unsignedBigInteger('credit')->default(0);
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->uuid('asset_id')->nullable();
            $table->uuid('operation_id')->nullable();
            $table->uuid('branch_id')->nullable();
            $table->string('description', 200)->nullable();

            $table->unique(['entry_id', 'line_no']);
            $table->index(['business_id', 'account_id', 'entry_date']);
            $table->index(['business_id', 'party_id']);
            $table->index(['business_id', 'asset_id']);
            $table->index(['business_id', 'operation_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_kind_check CHECK (entry_kind IN ('original', 'reversal', 'adjustment'))");
            DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_total_check CHECK (total > 0)");
            DB::statement("ALTER TABLE ledger_entries ADD CONSTRAINT ledger_entries_reason_check CHECK (entry_kind <> 'reversal' OR reason IS NOT NULL)");
            DB::statement('ALTER TABLE ledger_lines ADD CONSTRAINT ledger_lines_one_side_check CHECK ((debit = 0) <> (credit = 0))');

            // Insert-only books: no UPDATE or DELETE (stand-in for FR-M13.11-02).
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION ledger_rows_are_final() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'ledger rows cannot be changed or deleted; post a reversal instead';
                END;
                $$ LANGUAGE plpgsql;

                CREATE TRIGGER ledger_entries_final BEFORE UPDATE OR DELETE ON ledger_entries
                    FOR EACH ROW EXECUTE FUNCTION ledger_rows_are_final();
                CREATE TRIGGER ledger_lines_final BEFORE UPDATE OR DELETE ON ledger_lines
                    FOR EACH ROW EXECUTE FUNCTION ledger_rows_are_final();

                CREATE OR REPLACE FUNCTION ledger_entry_balanced() RETURNS trigger AS $$
                DECLARE
                    d bigint;
                    c bigint;
                    n integer;
                BEGIN
                    SELECT COALESCE(SUM(debit), 0), COALESCE(SUM(credit), 0), COUNT(*)
                        INTO d, c, n FROM ledger_lines WHERE entry_id = NEW.entry_id;
                    IF d <> c OR n < 2 THEN
                        RAISE EXCEPTION 'ledger entry % does not balance (BR-LED-01)', NEW.entry_id;
                    END IF;
                    RETURN NULL;
                END;
                $$ LANGUAGE plpgsql;

                CREATE CONSTRAINT TRIGGER ledger_lines_balanced AFTER INSERT ON ledger_lines
                    DEFERRABLE INITIALLY DEFERRED
                    FOR EACH ROW EXECUTE FUNCTION ledger_entry_balanced();
                SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared(<<<'SQL'
                DROP TRIGGER IF EXISTS ledger_lines_balanced ON ledger_lines;
                DROP TRIGGER IF EXISTS ledger_lines_final ON ledger_lines;
                DROP TRIGGER IF EXISTS ledger_entries_final ON ledger_entries;
                DROP FUNCTION IF EXISTS ledger_entry_balanced();
                DROP FUNCTION IF EXISTS ledger_rows_are_final();
                SQL);
        }

        Schema::dropIfExists('ledger_lines');
        Schema::dropIfExists('ledger_entries');
    }
};
