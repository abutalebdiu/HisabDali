<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M36.06 What looks unusual in the books. Added by hand (batch 24).
 *
 *  - book_warnings: one row for one thing (unique_key), with the figures it
 *    was found with (facts) and what a person said about it. It holds no
 *    names and changes no figure of the books. gone_at: it is no longer so
 *    (the voucher was reversed, the stock is above zero again).
 *  - book_warning_mutes: "tell me no more of this", for a heading, a driver,
 *    an item or an account, until a day.
 *  - book_warning_looks: when a business was looked at and told, so that the
 *    night only reads what is new.
 *  - two indexes, by the moment an entry was written: whatever the size of
 *    the books, the night asks "anything new since then?".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('book_warnings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // expense, deposit, stock, cash: what a business switches on and off, and what a person may see.
            $table->string('topic', 10);
            $table->string('kind', 24);
            $table->string('unique_key', 120);
            $table->foreignUuid('account_id')->nullable()->constrained('accounts')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->nullable()->constrained('assets')->cascadeOnDelete();
            $table->foreignUuid('item_id')->nullable()->constrained('items')->cascadeOnDelete();
            $table->foreignUuid('stock_location_id')->nullable()->constrained('stock_locations')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->cascadeOnDelete();
            // The first of two that are alike.
            $table->foreignUuid('other_voucher_id')->nullable()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('stock_entry_id')->nullable()->constrained('stock_entries')->cascadeOnDelete();
            $table->foreignUuid('cash_count_id')->nullable()->constrained('cash_counts')->cascadeOnDelete();
            $table->date('day');
            // What it is about: the cost, what is missing, the difference.
            $table->bigInteger('amount_paisa')->default(0);
            $table->jsonb('facts')->default('{}');
            // new, seen, ok (it is right), wrong (being put right).
            $table->string('state', 10)->default('new');
            $table->string('note', 200)->nullable();
            $table->foreignUuid('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('found_at');
            $table->timestamp('gone_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'found_at']);
            // What the foreign keys look for.
            $table->index('voucher_id');
            $table->index('other_voucher_id');
        });

        Schema::create('book_warning_mutes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24);
            // The heading, driver, vehicle, item or account, by what the kind is about (BookWarning::SUBJECTS); empty: all of the kind.
            $table->uuid('subject_id')->nullable();
            $table->date('until');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('book_warning_looks', function (Blueprint $table) {
            $table->foreignUuid('business_id')->primary()->constrained()->cascadeOnDelete();
            // Everything written before this moment was read.
            $table->timestamp('looked_at')->nullable();
            // The last try of the night, also one that failed.
            $table->timestamp('tried_at')->nullable();
            $table->timestamp('told_at')->nullable();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            // One thing once; what went away and came back may be told again.
            DB::statement('CREATE UNIQUE INDEX book_warnings_once ON book_warnings (business_id, unique_key) WHERE gone_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX book_warning_mutes_once ON book_warning_mutes (business_id, kind, subject_id) NULLS NOT DISTINCT');
            DB::statement("ALTER TABLE book_warnings ADD CONSTRAINT book_warnings_topic_check CHECK (topic IN ('expense', 'deposit', 'stock', 'cash'))");
            DB::statement("ALTER TABLE book_warnings ADD CONSTRAINT book_warnings_state_check CHECK (state IN ('new', 'seen', 'ok', 'wrong'))");
            DB::statement("ALTER TABLE book_warnings ADD CONSTRAINT book_warnings_facts_check CHECK (jsonb_typeof(facts) = 'object')");
        } else {
            Schema::table('book_warnings', fn (Blueprint $table) => $table->index(['business_id', 'unique_key'], 'book_warnings_once'));
            Schema::table('book_warning_mutes', fn (Blueprint $table) => $table->unique(['business_id', 'kind', 'subject_id'], 'book_warning_mutes_once'));
        }

        Schema::table('vouchers', fn (Blueprint $table) => $table->index(['business_id', 'created_at'], 'vouchers_written'));
        Schema::table('ledger_entries', fn (Blueprint $table) => $table->index(['business_id', 'posted_at'], 'ledger_entries_written'));
    }

    public function down(): void
    {
        Schema::table('ledger_entries', fn (Blueprint $table) => $table->dropIndex('ledger_entries_written'));
        Schema::table('vouchers', fn (Blueprint $table) => $table->dropIndex('vouchers_written'));
        Schema::dropIfExists('book_warning_looks');
        Schema::dropIfExists('book_warning_mutes');
        Schema::dropIfExists('book_warnings');
    }
};
