<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M40.03 The sheet of a city bus: one bus, one day, one shift; its rounds,
 * the tickets sold and the costs paid out of the day's cash. Money in paisa.
 * What was short or over is written when the day is closed; the books are the
 * voucher's. Written only by App\Modules\CityBus\Support\Sheets. Added by
 * hand (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bus_sheets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            $table->date('day');
            $table->string('shift', 5)->default('full');
            // draft: being written; closed: in the books; stood: the bus did not run.
            $table->string('state', 6)->default('draft');
            $table->foreignUuid('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignUuid('conductor_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignUuid('helper_id')->nullable()->constrained('parties')->nullOnDelete();
            // How many rounds, when they are not written one by one.
            $table->smallInteger('rounds_typed')->nullable();
            $table->string('stood_reason', 10)->nullable();
            $table->string('note', 300)->nullable();
            // Money handed over, and where it went.
            $table->bigInteger('handed_paisa')->nullable();
            $table->foreignUuid('account_id')->nullable()->constrained('accounts')->nullOnDelete();
            // Short: the conductor owes it, or it is let off. Over: income, or set against what the conductor owes.
            $table->string('short_to', 9)->default('conductor');
            $table->string('over_to', 9)->default('income');
            $table->string('diff_reason', 200)->nullable();
            // Handed over less what should have come, when closed.
            $table->bigInteger('diff_paisa')->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->unique(['asset_id', 'day', 'shift']);
            $table->index(['business_id', 'day']);
            $table->index(['conductor_id', 'day']);
        });

        Schema::create('bus_rounds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('bus_sheet_id')->constrained('bus_sheets')->cascadeOnDelete();
            $table->smallInteger('position');
            $table->foreignUuid('bus_route_id')->nullable()->constrained('bus_routes');
            $table->time('out_at')->nullable();
            $table->time('in_at')->nullable();
            $table->string('note', 120)->nullable();
            $table->uuid('form_key');
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->unique(['bus_sheet_id', 'position']);
            $table->index('bus_route_id');
        });

        Schema::create('bus_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('bus_sheet_id')->constrained('bus_sheets')->cascadeOnDelete();
            // Empty: of the whole day.
            $table->foreignUuid('bus_round_id')->nullable()->constrained('bus_rounds')->cascadeOnDelete();
            // fare: so many at a fare; book: torn from a ticket book; sum: one sum of money.
            $table->string('kind', 4);
            $table->string('name', 60)->nullable();
            $table->bigInteger('fare_paisa')->nullable();
            $table->string('series', 20)->nullable();
            $table->integer('first_no')->nullable();
            $table->integer('last_no')->nullable();
            // Of those numbers, given back unused.
            $table->integer('returned')->default(0);
            $table->integer('count')->nullable();
            $table->bigInteger('amount_paisa');
            $table->uuid('form_key')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index('bus_sheet_id');
            $table->index('bus_round_id');
            $table->index(['business_id', 'fare_paisa', 'first_no']);
        });

        Schema::create('bus_costs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('bus_sheet_id')->constrained('bus_sheets')->cascadeOnDelete();
            $table->string('kind', 13);
            $table->bigInteger('amount_paisa');
            // Hundredths of a percent of the tickets; the sum follows them until the day is closed.
            $table->integer('percent_bp')->nullable();
            $table->string('note', 120)->nullable();
            // The entry of the fuel book this money is for (M40.02); no foreign key, that module must not hang on this one.
            $table->uuid('fuel_fill_id')->nullable();
            $table->timestamps();

            $table->unique(['bus_sheet_id', 'kind']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bus_sheets ADD CONSTRAINT bus_sheets_words_check CHECK (shift IN ('full', 'day', 'night') AND state IN ('draft', 'closed', 'stood') AND short_to IN ('conductor', 'let_off') AND over_to IN ('income', 'conductor') AND (handed_paisa IS NULL OR handed_paisa >= 0))");
            DB::statement("ALTER TABLE bus_tickets ADD CONSTRAINT bus_tickets_kind_check CHECK (kind IN ('fare', 'book', 'sum') AND amount_paisa >= 0 AND returned >= 0 AND (kind = 'sum' OR (fare_paisa > 0 AND count >= 0)) AND (kind <> 'book' OR (first_no >= 0 AND last_no >= first_no AND returned <= last_no - first_no + 1)))");
            DB::statement('ALTER TABLE bus_costs ADD CONSTRAINT bus_costs_sum_check CHECK (amount_paisa >= 0 AND (percent_bp IS NULL OR (percent_bp > 0 AND percent_bp <= 10000)))');
            // One sum for the whole day.
            DB::statement("CREATE UNIQUE INDEX bus_tickets_one_sum ON bus_tickets (bus_sheet_id) WHERE kind = 'sum' AND bus_round_id IS NULL");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bus_costs');
        Schema::dropIfExists('bus_tickets');
        Schema::dropIfExists('bus_rounds');
        Schema::dropIfExists('bus_sheets');
    }
};
