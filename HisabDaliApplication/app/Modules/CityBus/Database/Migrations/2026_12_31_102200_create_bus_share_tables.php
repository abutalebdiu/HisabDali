<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M40.03 The owners of a bus and the income shared among them. bus_terms:
 * from which day on which shares and which management fee count (a change is a
 * new row). bus_owners: the shares, in hundredths of a percent, together
 * 10000; without a party it is the business's own. bus_shares: a time that
 * was shared, as it was worked out on that day; bus_share_parts: what each
 * got. Written only by App\Modules\CityBus\Support\{Owners, Sharing}. What an
 * owner is owed is read from the ledger (2150). Added by hand (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bus_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            $table->date('from_on');
            $table->string('fee_kind', 7)->default('none');
            // A day the bus ran, in paisa; or hundredths of a percent of the income.
            $table->bigInteger('fee_paisa')->default(0);
            $table->integer('fee_bp')->default(0);
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['asset_id', 'from_on']);
            $table->index('business_id');
        });

        Schema::create('bus_owners', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('bus_terms_id')->constrained('bus_terms')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties');
            $table->integer('percent_bp');
            $table->timestamps();

            $table->unique(['bus_terms_id', 'party_id']);
            $table->index('party_id');
        });

        Schema::create('bus_shares', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            $table->foreignUuid('bus_terms_id')->nullable()->constrained('bus_terms')->nullOnDelete();
            $table->date('from_on');
            $table->date('to_on');
            $table->bigInteger('income_paisa');
            $table->bigInteger('cost_paisa');
            // Written later into days that were shared before.
            $table->bigInteger('late_paisa')->default(0);
            // A loss of the time before; never above zero.
            $table->bigInteger('carried_paisa')->default(0);
            $table->bigInteger('fee_paisa')->default(0);
            // Income - cost + late + carried - fee; below zero it goes to the next time.
            $table->bigInteger('result_paisa');
            $table->integer('days_run')->default(0);
            // Which lines of the vehicle's money counted, and those lines as they were.
            $table->jsonb('counted');
            $table->jsonb('detail');
            $table->string('state', 6)->default('posted');
            // None when there is nothing for the others: a loss, or all is the own share.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 500)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['asset_id', 'to_on']);
            $table->index('business_id');
        });

        Schema::create('bus_share_parts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('bus_share_id')->constrained('bus_shares')->cascadeOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties');
            $table->integer('percent_bp');
            $table->bigInteger('amount_paisa');
            $table->timestamps();

            $table->unique(['bus_share_id', 'party_id']);
            $table->index('party_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE bus_terms ADD CONSTRAINT bus_terms_fee_check CHECK (fee_kind IN ('none', 'day', 'percent') AND fee_paisa >= 0 AND fee_bp BETWEEN 0 AND 10000)");
            DB::statement('ALTER TABLE bus_owners ADD CONSTRAINT bus_owners_percent_check CHECK (percent_bp BETWEEN 0 AND 10000)');
            DB::statement('CREATE UNIQUE INDEX bus_owners_one_own ON bus_owners (bus_terms_id) WHERE party_id IS NULL');
            DB::statement("ALTER TABLE bus_shares ADD CONSTRAINT bus_shares_days_check CHECK (to_on >= from_on AND carried_paisa <= 0 AND fee_paisa >= 0 AND state IN ('posted', 'undone'))");
            // The same time is never shared twice; the rest of overlaps is refused while the bus is locked.
            DB::statement("CREATE UNIQUE INDEX bus_shares_once_from ON bus_shares (asset_id, from_on) WHERE state = 'posted'");
            DB::statement("CREATE UNIQUE INDEX bus_shares_once_to ON bus_shares (asset_id, to_on) WHERE state = 'posted'");
            DB::statement('CREATE UNIQUE INDEX bus_share_parts_one_own ON bus_share_parts (bus_share_id) WHERE party_id IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bus_share_parts');
        Schema::dropIfExists('bus_shares');
        Schema::dropIfExists('bus_owners');
        Schema::dropIfExists('bus_terms');
    }
};
