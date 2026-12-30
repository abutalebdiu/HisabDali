<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M81.16 Yearly maintenance contracts between a buyer and a provider:
 *
 *  service_plans              what a provider offers (none at the start);
 *  service_contracts          one contract, with its terms and price as they
 *                             were when it was asked for;
 *  service_contract_units     what it is for ("বসার ঘর, দেড় টন");
 *  service_contract_visits    the visits that are due, each with its share of
 *                             the price, and the free call-outs that were used;
 *  service_contract_payments  money the provider wrote down;
 *  service_bookings.service_contract_id  a visit is a usual booking.
 *
 * service_office_id and service_office_place_id have no foreign key here: the
 * tables of offices come with a later migration. Written only by App\Modules\ServicePlans\Support. Added
 * by hand (batch 48).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('service_provider_id')->constrained('service_providers')->cascadeOnDelete();
            $table->foreignUuid('service_item_id')->constrained('service_items')->cascadeOnDelete();
            $table->foreignUuid('service_option_id')->nullable()->constrained('service_options')->nullOnDelete();
            $table->string('name', 80);
            // One job on each line.
            $table->string('work', 1000);
            $table->string('not_included', 500)->nullable();
            $table->unsignedSmallInteger('months');
            $table->unsignedSmallInteger('visits');
            // For one unit, the whole term; from tier_from units on, each costs tier_paisa.
            $table->bigInteger('price_paisa');
            $table->unsignedSmallInteger('tier_from')->nullable();
            $table->bigInteger('tier_paisa')->nullable();
            $table->unsignedSmallInteger('pay_parts')->default(1);
            $table->unsignedSmallInteger('callouts')->default(0);
            $table->unsignedSmallInteger('labour_bp')->default(0);
            $table->unsignedSmallInteger('parts_bp')->default(0);
            $table->string('state', 10)->default('draft'); // draft, on, off
            // An admin took it down: it stays off until an admin lets it go.
            $table->timestamp('stopped_at')->nullable();
            $table->string('stopped_why', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'state']);
            $table->index(['service_item_id', 'state']);
        });

        Schema::create('service_contracts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique(); // SC-YYMMDD-0001
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->foreignUuid('service_provider_id')->nullable()->constrained('service_providers')->nullOnDelete();
            $table->string('provider_name', 100);
            $table->foreignUuid('service_plan_id')->nullable()->constrained('service_plans')->nullOnDelete();
            $table->foreignUuid('service_item_id')->nullable()->constrained('service_items')->nullOnDelete();
            $table->foreignUuid('service_option_id')->nullable()->constrained('service_options')->nullOnDelete();
            $table->jsonb('service_name');
            $table->jsonb('option_name')->nullable();
            $table->uuid('service_office_id')->nullable()->index();
            $table->uuid('service_office_place_id')->nullable();
            $table->uuid('renewed_from_id')->nullable();
            // asked, active, ended (the term is over), cancelled (refused, no answer, taken back or ended early: closed_by and close_reason).
            $table->string('state', 10)->default('asked');
            $table->jsonb('terms');
            $table->unsignedSmallInteger('units_count');
            $table->bigInteger('unit_paisa');
            $table->bigInteger('price_paisa');
            $table->string('buyer_name', 100);
            $table->string('district', 40);
            $table->string('upazila', 80);
            $table->string('address', 300);
            $table->date('wish_month');
            $table->string('words', 500)->nullable();
            $table->timestamp('answer_by')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_by', 10)->nullable(); // buyer, provider, system
            $table->string('close_reason', 300)->nullable();
            // Ended early: what was worked out, what the provider offers to give back, the buyer's yes, and that it was given.
            $table->bigInteger('back_worked_paisa')->nullable();
            $table->bigInteger('back_paisa')->nullable();
            $table->timestamp('back_said_at')->nullable();
            $table->timestamp('back_agreed_at')->nullable();
            $table->string('back_method', 10)->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->foreignUuid('settled_by')->nullable()->constrained('users')->nullOnDelete();
            // The provider's own books.
            $table->boolean('in_books')->default(false);
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->foreignUuid('start_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('end_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamp('end_told_at')->nullable();
            $table->uuid('form_key')->unique();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index(['business_id', 'state', 'ends_on']);
            $table->index(['state', 'answer_by']);
            $table->index('renewed_from_id');
        });

        Schema::create('service_contract_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_contract_id')->constrained('service_contracts')->cascadeOnDelete();
            $table->string('name', 120);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->index(['service_contract_id', 'sort']);
        });

        Schema::table('service_bookings', function (Blueprint $table) {
            $table->foreignUuid('service_contract_id')->nullable()->constrained('service_contracts')->nullOnDelete();
            $table->index('service_contract_id');
        });

        Schema::create('service_contract_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_contract_id')->constrained('service_contracts')->cascadeOnDelete();
            $table->unsignedSmallInteger('no');
            $table->string('kind', 10)->default('visit'); // visit, callout (a free one in between)
            $table->date('due_month');
            $table->string('state', 10)->default('due'); // due, booked, done, missed (its month went by, still possible in the term), skipped (the contract ended early)
            $table->foreignUuid('booking_id')->nullable()->unique()->constrained('service_bookings')->nullOnDelete();
            $table->bigInteger('worth_paisa')->default(0);
            $table->timestamp('done_at')->nullable();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamp('told_at')->nullable();
            $table->timestamps();
            $table->unique(['service_contract_id', 'kind', 'no']);
            $table->index(['state', 'due_month']);
        });

        Schema::create('service_contract_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_contract_id')->constrained('service_contracts')->cascadeOnDelete();
            $table->unsignedSmallInteger('no');
            $table->bigInteger('amount_paisa');
            $table->string('method', 10);
            $table->date('taken_on');
            $table->foreignUuid('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undone_why', 200)->nullable();
            $table->uuid('form_key')->unique();
            $table->timestamps();
            $table->unique(['service_contract_id', 'no']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_plans ADD CONSTRAINT service_plans_check CHECK (state IN ('draft', 'on', 'off') AND price_paisa > 0 AND months > 0 AND visits > 0 AND pay_parts > 0 AND labour_bp <= 10000 AND parts_bp <= 10000 AND (tier_from IS NULL) = (tier_paisa IS NULL) AND (tier_paisa IS NULL OR tier_paisa > 0))");
            DB::statement("ALTER TABLE service_contracts ADD CONSTRAINT service_contracts_check CHECK (state IN ('asked', 'active', 'ended', 'cancelled') AND price_paisa > 0 AND units_count > 0 AND (back_paisa IS NULL OR back_paisa >= 0) AND (state NOT IN ('active', 'ended') OR (starts_on IS NOT NULL AND ends_on >= starts_on)))");
            // One request to renew at a time, and one renewal of each contract.
            DB::statement("CREATE UNIQUE INDEX service_contracts_one_renewal ON service_contracts (renewed_from_id) WHERE renewed_from_id IS NOT NULL AND state <> 'cancelled'");
            DB::statement("ALTER TABLE service_contract_visits ADD CONSTRAINT service_contract_visits_check CHECK (kind IN ('visit', 'callout') AND state IN ('due', 'booked', 'done', 'missed', 'skipped') AND worth_paisa >= 0 AND (state <> 'booked' OR booking_id IS NOT NULL))");
            DB::statement('ALTER TABLE service_contract_payments ADD CONSTRAINT service_contract_payments_check CHECK (amount_paisa > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_contract_payments');
        Schema::dropIfExists('service_contract_visits');
        Schema::table('service_bookings', fn (Blueprint $table) => $table->dropConstrainedForeignId('service_contract_id'));
        Schema::dropIfExists('service_contract_units');
        Schema::dropIfExists('service_contracts');
        Schema::dropIfExists('service_plans');
    }
};
