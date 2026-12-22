<?php

use App\Support\Sync\ClientId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M13.10 Things bought in instalments. Added by hand (batch 21).
 *
 * instalment_plans: one thing (an asset), who sold it, what it costs and the
 * terms. Each plan is also one operations row (type instalment_purchase), so
 * its vouchers and ledger lines carry it, as a loan does: what is still owed
 * and what was paid is read from the ledger, never stored.
 * instalment_rows: the agreed instalments, principal and interest apart.
 * Whether one is paid follows the money.
 * instalment_changes: the terms before and after every change, with the reason.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instalment_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->restrictOnDelete();
            // KS-26-SRV0-0001, the same as operations.code.
            $table->string('code', 20);
            // The seller or the bank that is paid.
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->restrictOnDelete();
            // The fixed asset account the price stands on; none for a plan from before HisabDali.
            $table->foreignUuid('account_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->date('bought_on');
            $table->boolean('is_opening')->default(false);
            $table->date('opening_on')->nullable();

            // Cash price and what was paid at once; an opening plan: what was still owed without interest, and 0.
            $table->bigInteger('price_paisa');
            $table->bigInteger('down_paisa')->default(0);
            // Interest of the whole term as it stands now.
            $table->bigInteger('charge_paisa')->default(0);
            // Interest the seller let go when all was paid early.
            $table->bigInteger('rebate_paisa')->default(0);

            $table->string('freq', 10);
            $table->smallInteger('every')->default(1);
            $table->smallInteger('count');
            $table->date('first_due_on');
            $table->smallInteger('remind_before_days')->default(0);
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();

            $table->string('state', 12)->default('active');
            $table->date('ended_on')->nullable();
            $table->uuid('first_voucher_id')->nullable();
            $table->uuid('settle_voucher_id')->nullable();
            // The plan wrote the buying day and price on the asset, so cancelling takes them off again.
            $table->boolean('filled_asset')->default(false);
            $table->string('notes', 500)->nullable();
            $table->integer('version')->default(1);
            ClientId::addColumns($table);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'code']);
            $table->index(['business_id', 'state']);
            $table->index(['business_id', 'party_id']);
        });

        Schema::create('instalment_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('instalment_plans')->cascadeOnDelete();
            $table->smallInteger('no');
            $table->date('due_on');
            $table->bigInteger('principal_paisa');
            $table->bigInteger('interest_paisa')->default(0);
            $table->timestamps();

            $table->unique(['plan_id', 'no']);
            $table->index(['business_id', 'due_on']);
        });

        Schema::create('instalment_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('instalment_plans')->cascadeOnDelete();
            $table->string('reason', 250);
            $table->jsonb('before');
            $table->jsonb('after');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('business_id');
            $table->index(['plan_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            // A thing is bought once: one running plan for one asset, even when two people press at the same moment.
            DB::statement("CREATE UNIQUE INDEX instalment_plans_one_running ON instalment_plans (asset_id) WHERE state = 'active'");
            DB::statement("ALTER TABLE instalment_plans ADD CONSTRAINT instalment_plans_state_check CHECK (state IN ('active', 'settled', 'cancelled'))");
            DB::statement("ALTER TABLE instalment_plans ADD CONSTRAINT instalment_plans_terms_check CHECK (freq IN ('weekly', 'monthly') AND every >= 1 AND count >= 1 AND remind_before_days BETWEEN 0 AND 30)");
            DB::statement('ALTER TABLE instalment_plans ADD CONSTRAINT instalment_plans_money_check CHECK (price_paisa > 0 AND down_paisa >= 0 AND down_paisa < price_paisa AND charge_paisa >= 0 AND rebate_paisa BETWEEN 0 AND charge_paisa)');
            DB::statement('ALTER TABLE instalment_rows ADD CONSTRAINT instalment_rows_money_check CHECK (principal_paisa >= 0 AND interest_paisa >= 0 AND principal_paisa + interest_paisa > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('instalment_changes');
        Schema::dropIfExists('instalment_rows');
        Schema::dropIfExists('instalment_plans');
    }
};
