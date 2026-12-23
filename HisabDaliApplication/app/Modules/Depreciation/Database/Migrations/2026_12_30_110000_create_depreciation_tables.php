<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M33.05 Depreciation. asset_books: an asset whose cost stands in the books,
 * once for each asset. asset_depreciation_terms: the rule somebody confirmed
 * for it, a new row for every change. asset_depreciation_runs and _lines: what
 * was posted for a period, once for each asset and period. asset_disposals: an
 * asset sold, given up or lost. The sums here are what a paper said on its
 * day; what an asset cost and has lost so far is always read from the ledger.
 * Written only by App\Modules\Depreciation\Support. Added by hand (batch 25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_books', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            // tagged: the books knew it already; untagged: the sum stood there without a name; now: bought now; before: bought before HisabDali.
            $table->string('way', 10);
            $table->foreignUuid('account_id')->constrained('accounts');
            $table->date('bought_on');
            $table->date('used_from');
            // The asset_cost voucher; none when nothing had to be written.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            // active, gone (sold, given up, lost), cancelled.
            $table->string('state', 10)->default('active');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state']);
        });

        Schema::create('asset_depreciation_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_book_id')->constrained('asset_books')->cascadeOnDelete();
            $table->smallInteger('version');
            // straight (equal parts), reducing (of what is left), none.
            $table->string('method', 10);
            // Hundredths of a percent a year: 1000 = 10%.
            $table->integer('rate_bp')->nullable();
            // Or the whole life in months.
            $table->smallInteger('life_months')->nullable();
            $table->bigInteger('residual_paisa')->default(0);
            // What the sum is made from: the cost, and what was lost before this rule begins.
            $table->bigInteger('cost_paisa');
            $table->bigInteger('opening_paisa')->default(0);
            // The life is counted from the first use, what is posted from the day the rule begins.
            $table->date('used_from');
            $table->date('effective_on');
            // The voucher of older depreciation brought in with a change of the rule.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at');
            $table->timestamp('dropped_at')->nullable();
            $table->timestamps();

            $table->unique(['asset_book_id', 'version']);
        });

        Schema::create('asset_depreciation_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('period_kind', 5);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->bigInteger('total_paisa');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'ends_on']);
        });

        Schema::create('asset_disposals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_book_id')->constrained('asset_books')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            // sold, given_up, lost.
            $table->string('kind', 10);
            $table->date('gone_on');
            $table->bigInteger('price_paisa')->default(0);
            $table->bigInteger('received_paisa')->default(0);
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->bigInteger('cost_paisa');
            $table->bigInteger('depreciation_paisa');
            // Price less what was left in the books; below zero is a loss.
            $table->bigInteger('gain_paisa');
            $table->string('reason', 200)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'gone_on']);
        });

        Schema::create('asset_depreciation_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // Of a period, or of the last days before the asset went.
            $table->foreignUuid('run_id')->nullable()->constrained('asset_depreciation_runs')->cascadeOnDelete();
            $table->foreignUuid('disposal_id')->nullable()->constrained('asset_disposals')->cascadeOnDelete();
            $table->foreignUuid('asset_book_id')->constrained('asset_books')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            $table->foreignUuid('term_id')->constrained('asset_depreciation_terms')->cascadeOnDelete();
            $table->date('from_on');
            $table->date('to_on');
            $table->bigInteger('amount_paisa');
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();

            $table->index(['asset_book_id', 'to_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX asset_books_one_of_asset ON asset_books (asset_id) WHERE state <> 'cancelled'");
            DB::statement('CREATE UNIQUE INDEX asset_depreciation_lines_once ON asset_depreciation_lines (asset_book_id, to_on) WHERE undone_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX asset_disposals_once ON asset_disposals (asset_id) WHERE undone_at IS NULL');
            DB::statement("ALTER TABLE asset_books ADD CONSTRAINT asset_books_check CHECK (way IN ('tagged', 'untagged', 'now', 'before') AND state IN ('active', 'gone', 'cancelled'))");
            DB::statement('ALTER TABLE asset_depreciation_terms ADD CONSTRAINT asset_depreciation_terms_check CHECK (cost_paisa > 0 AND residual_paisa >= 0 AND opening_paisa >= 0 AND residual_paisa + opening_paisa <= cost_paisa AND ('
                ."(method = 'none' AND rate_bp IS NULL AND life_months IS NULL) OR (method = 'reducing' AND rate_bp BETWEEN 1 AND 10000 AND life_months IS NULL)"
                ." OR (method = 'straight' AND ((rate_bp BETWEEN 1 AND 10000 AND life_months IS NULL) OR (rate_bp IS NULL AND life_months > 0)))))");
            DB::statement("ALTER TABLE asset_depreciation_runs ADD CONSTRAINT asset_depreciation_runs_check CHECK (period_kind IN ('month', 'year') AND starts_on <= ends_on AND total_paisa > 0)");
            DB::statement('ALTER TABLE asset_depreciation_lines ADD CONSTRAINT asset_depreciation_lines_check CHECK (amount_paisa > 0 AND from_on <= to_on AND (run_id IS NULL) <> (disposal_id IS NULL))');
            DB::statement("ALTER TABLE asset_disposals ADD CONSTRAINT asset_disposals_check CHECK (kind IN ('sold', 'given_up', 'lost') AND price_paisa >= 0 AND received_paisa BETWEEN 0 AND price_paisa)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_depreciation_lines');
        Schema::dropIfExists('asset_disposals');
        Schema::dropIfExists('asset_depreciation_runs');
        Schema::dropIfExists('asset_depreciation_terms');
        Schema::dropIfExists('asset_books');
    }
};
