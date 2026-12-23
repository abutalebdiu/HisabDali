<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M44.05 Costs of the groups of a travel agency: what is planned, what was
 * written, what suppliers gave back, and the voucher that takes the costs in
 * when the group leaves. A row counts while its voucher stands; sums are
 * read from the ledger. Written only by App\Modules\TravelCosts\Support.
 * Added by hand (batch 28).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_costs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('group_id')->constrained('travel_groups');
            // tickets (5961), stay (5962), other (5963).
            $table->string('kind', 10);
            // Null: paid at once to somebody who is not written down.
            $table->foreignUuid('party_id')->nullable()->constrained('parties');
            $table->string('what', 150);
            // So many people at so much each, or only one sum.
            $table->integer('people')->nullable();
            $table->bigInteger('each_paisa')->nullable();
            $table->bigInteger('total_paisa');
            $table->date('spent_on');
            $table->string('note', 300)->nullable();
            // Where the voucher put it: 1160 (before the journey), 5961 to 5963 (after it), 5964 (the group was cancelled).
            $table->string('account', 4);
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['group_id', 'spent_on']);
            $table->index('party_id');
        });

        Schema::create('travel_cost_backs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('cost_id')->constrained('travel_costs')->cascadeOnDelete();
            // What comes back, the part of it that goes to the supplier's account (2010) and not into the hand, and what is lost (5964).
            $table->bigInteger('back_paisa')->default(0);
            $table->bigInteger('due_paisa')->default(0);
            $table->bigInteger('lost_paisa')->default(0);
            $table->date('day');
            $table->string('reason', 200)->nullable();
            // The account it was taken out of: 1160, 5961 to 5963 or 5964.
            $table->string('account', 4);
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index('cost_id');
        });

        Schema::create('travel_cost_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('group_id')->constrained('travel_groups')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->bigInteger('each_paisa')->default(0);
            $table->bigInteger('fixed_paisa')->default(0);
            $table->timestamps();

            $table->unique(['group_id', 'kind']);
        });

        // One row for a group, never two: the voucher (travel_cost_done) that stands for the change from 1160 to the costs.
        Schema::create('travel_cost_dones', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('group_id')->unique()->constrained('travel_groups')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            // Paisa of each kind that went from 1160 to its cost account; below zero the other way.
            $table->jsonb('sums');
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE travel_costs ADD CONSTRAINT travel_costs_check CHECK (kind IN ('tickets', 'stay', 'other') AND total_paisa > 0 AND account IN ('1160', '5961', '5962', '5963', '5964'))");
            DB::statement("ALTER TABLE travel_cost_backs ADD CONSTRAINT travel_cost_backs_check CHECK (back_paisa >= 0 AND lost_paisa >= 0 AND back_paisa + lost_paisa > 0 AND due_paisa BETWEEN 0 AND back_paisa AND account IN ('1160', '5961', '5962', '5963', '5964') AND (account <> '5964' OR lost_paisa = 0))");
            DB::statement("ALTER TABLE travel_cost_plans ADD CONSTRAINT travel_cost_plans_check CHECK (kind IN ('tickets', 'stay', 'other') AND each_paisa >= 0 AND fixed_paisa >= 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_cost_dones');
        Schema::dropIfExists('travel_cost_plans');
        Schema::dropIfExists('travel_cost_backs');
        Schema::dropIfExists('travel_costs');
    }
};
