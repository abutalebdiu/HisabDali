<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M42.03 Packages paid in advance and membership cards of a salon:
 *
 *  salon_plans          what the owner offers (none at the start);
 *  salon_plan_services  the services of a package and how many times each;
 *  salon_packages       one package sold to one customer, with its own price
 *                       and end: a plan changed later moves no sold package;
 *  salon_package_lines  what is in it: times, worth, used and given up;
 *  salon_cards          the card of a customer, one open card each;
 *  salon_card_terms     the times it was paid for (sold and renewed), each
 *                       with the percent off of that day;
 *  salon_plan_events    longer, money back, taken as income, cancelled.
 *
 * What a customer still has is worth paisa - used_paisa - gone_paisa of the
 * lines, and that is what 2160 says. Written only by
 * App\Modules\SalonPackages\Support\Packages and Cards. Added by hand
 * (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salon_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10); // package, card
            $table->string('name', 80);
            $table->string('name_en', 80)->nullable();
            $table->bigInteger('price_paisa');
            // A package without months has no end; a card always has one.
            $table->unsignedSmallInteger('months')->nullable();
            // Card: hundredths of a percent off services and off goods.
            $table->unsignedSmallInteger('services_bp')->default(0);
            $table->unsignedSmallInteger('goods_bp')->default(0);
            // Package: how much of what is not used the owner gives back as a rule.
            $table->unsignedSmallInteger('back_percent')->default(100);
            $table->string('note', 200)->nullable();
            $table->string('status', 10)->default('active'); // active, archived
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'kind', 'status']);
        });

        Schema::create('salon_plan_services', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('plan_id')->constrained('salon_plans')->cascadeOnDelete();
            $table->foreignUuid('service_id')->constrained('salon_services')->cascadeOnDelete();
            $table->unsignedSmallInteger('uses');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->unique(['plan_id', 'service_id']);
            $table->index('service_id');
        });

        Schema::create('salon_packages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('plan_id')->nullable()->constrained('salon_plans')->nullOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('name_en', 80)->nullable();
            $table->bigInteger('price_paisa');
            $table->unsignedSmallInteger('back_percent')->default(100);
            $table->date('sold_on');
            $table->date('ends_on')->nullable();
            // running, finished (all used), returned (money back), ended (taken as income), reversed (the sale was undone).
            $table->string('state', 10)->default('running');
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'ends_on']);
            $table->index(['business_id', 'party_id']);
        });

        Schema::create('salon_package_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('package_id')->constrained('salon_packages')->cascadeOnDelete();
            $table->foreignUuid('service_id')->constrained('salon_services')->restrictOnDelete();
            $table->unsignedSmallInteger('uses');
            $table->bigInteger('paisa');
            $table->unsignedSmallInteger('used')->default(0);
            $table->bigInteger('used_paisa')->default(0);
            // Given back in money or taken as income without a use.
            $table->unsignedSmallInteger('gone')->default(0);
            $table->bigInteger('gone_paisa')->default(0);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->unique(['package_id', 'service_id']);
            $table->index('service_id');
        });

        Schema::create('salon_cards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->restrictOnDelete();
            $table->string('number', 12);
            $table->string('state', 10)->default('open'); // open, cancelled
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'number']);
            $table->index(['business_id', 'party_id']);
        });

        Schema::create('salon_card_terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('card_id')->constrained('salon_cards')->cascadeOnDelete();
            $table->foreignUuid('plan_id')->nullable()->constrained('salon_plans')->nullOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('name_en', 80)->nullable();
            $table->bigInteger('price_paisa');
            $table->unsignedSmallInteger('services_bp')->default(0);
            $table->unsignedSmallInteger('goods_bp')->default(0);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('state', 10)->default('running'); // running, cancelled, reversed
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['card_id', 'state', 'ends_on']);
            $table->index(['business_id', 'state', 'ends_on']);
        });

        Schema::create('salon_plan_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('package_id')->nullable()->constrained('salon_packages')->cascadeOnDelete();
            $table->foreignUuid('card_id')->nullable()->constrained('salon_cards')->cascadeOnDelete();
            $table->string('kind', 12); // longer, back, income, cancelled
            $table->date('day');
            $table->date('was_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->bigInteger('worth_paisa')->default(0);
            $table->bigInteger('back_paisa')->default(0);
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->restrictOnDelete();
            // back, income: what was taken off each line; cancelled: the terms.
            $table->jsonb('lines')->default('[]');
            $table->string('reason', 200)->nullable();
            $table->uuid('form_key')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['package_id', 'created_at']);
            $table->index(['card_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE salon_plans ADD CONSTRAINT salon_plans_kind_check CHECK (kind IN ('package', 'card') AND price_paisa > 0 AND services_bp <= 10000 AND goods_bp <= 10000 AND back_percent <= 100 AND (kind = 'package' OR months IS NOT NULL))");
            DB::statement("ALTER TABLE salon_packages ADD CONSTRAINT salon_packages_state_check CHECK (state IN ('running', 'finished', 'returned', 'ended', 'reversed') AND price_paisa > 0)");
            DB::statement('ALTER TABLE salon_package_lines ADD CONSTRAINT salon_package_lines_left_check CHECK (uses > 0 AND paisa >= 0 AND used_paisa >= 0 AND gone_paisa >= 0 AND used + gone <= uses AND used_paisa + gone_paisa <= paisa)');
            DB::statement("ALTER TABLE salon_cards ADD CONSTRAINT salon_cards_state_check CHECK (state IN ('open', 'cancelled'))");
            DB::statement("CREATE UNIQUE INDEX salon_cards_one_open ON salon_cards (business_id, party_id) WHERE state = 'open'");
            DB::statement("ALTER TABLE salon_card_terms ADD CONSTRAINT salon_card_terms_state_check CHECK (state IN ('running', 'cancelled', 'reversed') AND ends_on >= starts_on)");
            DB::statement("ALTER TABLE salon_plan_events ADD CONSTRAINT salon_plan_events_kind_check CHECK (kind IN ('longer', 'back', 'income', 'cancelled') AND (package_id IS NULL) <> (card_id IS NULL))");
        }
    }

    public function down(): void
    {
        foreach (['salon_plan_events', 'salon_card_terms', 'salon_cards', 'salon_package_lines', 'salon_packages', 'salon_plan_services', 'salon_plans'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
