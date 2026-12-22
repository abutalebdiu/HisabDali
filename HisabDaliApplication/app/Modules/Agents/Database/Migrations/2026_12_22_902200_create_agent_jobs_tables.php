<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M19.06, M19.07 One order offered to agents and carried by one of them, who
 * was asked, and the money between the agent and the seller. HisabDali holds
 * none of it. Written only by AgentJobs and AgentMoney. Added by hand (batch 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->constrained('seller_orders')->cascadeOnDelete();
            // Nobody yet while it is offered.
            $table->foreignUuid('delivery_agent_id')->nullable()->constrained('delivery_agents')->restrictOnDelete();
            $table->string('state', 10)->default('offered');
            $table->string('district', 40);
            $table->string('from_upazila', 80);
            $table->string('to_upazila', 80);
            $table->string('to_union', 80)->nullable();
            // union, upazila or district: what the fee was taken from.
            $table->string('tier', 10);
            $table->bigInteger('milli_kg')->default(0);
            // To take from the buyer; 0 when it was paid online.
            $table->bigInteger('collect_paisa')->default(0);
            // Fixed when offered; what is earned is known at the end.
            $table->bigInteger('fee_paisa');
            $table->smallInteger('back_percent')->default(0);
            $table->bigInteger('earned_paisa')->default(0);
            $table->string('fee_state', 10)->default('none');
            $table->timestamp('offered_at');
            $table->timestamp('offer_until');
            $table->timestamp('taken_at')->nullable();
            $table->timestamp('fetch_by')->nullable();
            // The seller says it when giving the goods; encrypted, emptied afterwards.
            $table->text('fetch_code')->nullable();
            $table->smallInteger('wrong_tries')->default(0);
            $table->timestamp('left_at')->nullable();
            $table->timestamp('turned_at')->nullable();
            $table->string('back_kind', 10)->nullable();
            // A private picture of the goods at the door.
            $table->string('proof_path', 200)->nullable();
            $table->timestamp('over_at')->nullable();
            $table->string('over_why', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['delivery_agent_id', 'state']);
            $table->index(['business_id', 'state']);
            $table->index(['seller_order_id', 'offered_at']);
        });

        Schema::create('agent_offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('agent_job_id')->constrained('agent_jobs')->cascadeOnDelete();
            $table->foreignUuid('delivery_agent_id')->constrained('delivery_agents')->cascadeOnDelete();
            $table->string('state', 10)->default('asked');
            $table->string('reason', 200)->nullable();
            $table->timestamp('answered_at')->nullable();

            $table->unique(['agent_job_id', 'delivery_agent_id']);
            $table->index(['delivery_agent_id', 'state']);
        });

        Schema::create('agent_settlements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('delivery_agent_id')->constrained('delivery_agents')->restrictOnDelete();
            // AM-26-000001.
            $table->string('number', 20)->unique();
            // cash = the agent gives the buyers' money, fee = the seller pays the agent.
            $table->string('kind', 5);
            $table->string('state', 10)->default('waiting');
            $table->bigInteger('cash_paisa')->default(0);
            $table->bigInteger('fee_paisa')->default(0);
            // What changes hands, and what the other side says really came.
            $table->bigInteger('said_paisa');
            $table->bigInteger('came_paisa')->nullable();
            $table->string('way', 10);
            $table->string('reference', 60)->nullable();
            $table->date('paid_on');
            $table->string('made_side', 10);
            $table->foreignUuid('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->string('reason', 300)->nullable();
            // The remit it became in the books; no foreign key, so that the older table can still be rolled back alone.
            $table->uuid('cod_remit_id')->nullable()->index();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();

            $table->index(['delivery_agent_id', 'state']);
            $table->index(['business_id', 'state']);
        });

        Schema::create('agent_settlement_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('agent_settlement_id')->constrained('agent_settlements')->cascadeOnDelete();
            $table->foreignUuid('agent_job_id')->constrained('agent_jobs')->cascadeOnDelete();
            $table->bigInteger('cash_paisa')->default(0);
            $table->bigInteger('fee_paisa')->default(0);

            $table->unique(['agent_settlement_id', 'agent_job_id']);
            $table->index('agent_job_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("CREATE UNIQUE INDEX agent_jobs_one_open ON agent_jobs (seller_order_id) WHERE state IN ('offered', 'taken', 'with_agent', 'returning')");
            DB::statement("ALTER TABLE agent_jobs ADD CONSTRAINT agent_jobs_state_check CHECK (state IN ('offered', 'taken', 'with_agent', 'returning', 'delivered', 'returned', 'refused', 'late', 'withdrawn', 'given_up') AND (state IN ('offered', 'refused', 'late', 'withdrawn') OR delivery_agent_id IS NOT NULL))");
            DB::statement("ALTER TABLE agent_jobs ADD CONSTRAINT agent_jobs_money_check CHECK (collect_paisa >= 0 AND fee_paisa >= 0 AND earned_paisa >= 0 AND back_percent BETWEEN 0 AND 100 AND fee_state IN ('none', 'due', 'waiting', 'paid') AND tier IN ('union', 'upazila', 'district'))");
            DB::statement("ALTER TABLE agent_offers ADD CONSTRAINT agent_offers_state_check CHECK (state IN ('asked', 'taken', 'no', 'missed'))");
            DB::statement("ALTER TABLE agent_settlements ADD CONSTRAINT agent_settlements_check CHECK (kind IN ('cash', 'fee') AND state IN ('waiting', 'confirmed', 'refused', 'withdrawn', 'taken_back') AND made_side IN ('agent', 'seller') AND way IN ('cash', 'bkash', 'nagad', 'rocket', 'bank') AND cash_paisa >= 0 AND fee_paisa >= 0 AND said_paisa >= 0)");
        }
    }

    public function down(): void
    {
        foreach (['agent_settlement_lines', 'agent_settlements', 'agent_offers', 'agent_jobs'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
