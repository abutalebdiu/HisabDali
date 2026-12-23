<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M81.13 The warranty of a service: "come again", the free visit that follows (a booking with a parent), what an admin gives the buyer for a damage, and the list of goods both agree on. Added by hand (batch 24). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_bookings', function (Blueprint $table) {
            // A free visit under the warranty of this booking.
            $table->foreignUuid('parent_id')->nullable()->constrained('service_bookings')->restrictOnDelete();
            $table->index('parent_id');
        });
        // The work cannot begin without a list of the goods that both agreed on. An option may say something else than its kind (null = as the kind).
        Schema::table('service_categories', fn (Blueprint $table) => $table->boolean('goods_list')->default(false));
        Schema::table('service_options', fn (Blueprint $table) => $table->boolean('goods_list')->nullable());
        DB::table('service_categories')->where('slug', 'shifting')->update(['goods_list' => true]);

        Schema::create('service_warranty_claims', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The first booking, never a free visit.
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            $table->smallInteger('no');
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            // asked, visit (the provider comes), refused, late (no answer), called_off (said yes and did not come), gone (no such provider any more), taken_back.
            $table->string('state', 12)->default('asked');
            $table->string('words', 500);
            $table->timestamp('asked_at');
            $table->timestamp('answer_by');
            $table->timestamp('answered_at')->nullable();
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 20)->nullable();
            $table->string('reason_words', 300)->nullable();
            $table->foreignUuid('visit_booking_id')->nullable()->constrained('service_bookings')->nullOnDelete();
            $table->foreignUuid('complaint_id')->nullable()->constrained('complaints')->nullOnDelete();
            $table->uuid('form_key')->unique();
            $table->timestamps();

            $table->unique(['service_booking_id', 'no']);
            $table->index(['business_id', 'state']);
            $table->index('visit_booking_id');
            $table->index('complaint_id');
            $table->index('user_id');
        });

        Schema::create('service_warranty_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_warranty_claim_id')->constrained('service_warranty_claims')->cascadeOnDelete();
            $table->string('file_path', 200);
            $table->integer('position')->default(0);
            $table->timestamp('created_at')->nullable();

            $table->index('service_warranty_claim_id');
        });

        Schema::create('service_goods_lists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            // Between the buyer and one provider: another provider needs a new yes.
            $table->foreignUuid('service_booking_ask_id')->unique()->constrained('service_booking_asks')->cascadeOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            // draft, agreed: from then on nothing in it changes but what arrived.
            $table->string('state', 10)->default('draft');
            // One more with every change: nobody agrees to a list that is not the one on the page.
            $table->integer('version')->default(1);
            $table->timestamp('buyer_agreed_at')->nullable();
            $table->timestamp('provider_agreed_at')->nullable();
            $table->string('provider_person', 100)->nullable();
            $table->foreignUuid('provider_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('agreed_at')->nullable();
            // The work began with it: with the buyer's code, or without.
            $table->timestamp('started_at')->nullable();
            $table->boolean('start_code')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->foreignUuid('complaint_id')->nullable()->constrained('complaints')->nullOnDelete();
            $table->timestamps();

            $table->index('service_booking_id');
            $table->index('business_id');
        });

        Schema::create('service_goods_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_goods_list_id')->constrained('service_goods_lists')->cascadeOnDelete();
            $table->integer('position')->default(0);
            $table->string('name', 100);
            $table->integer('quantity')->default(1);
            // good, used, marked, broken; and in words.
            $table->string('state', 10)->default('good');
            $table->string('note', 200)->nullable();
            // What it is worth, when the buyer wants to say so.
            $table->bigInteger('value_paisa')->nullable();
            $table->string('photo_path', 200)->nullable();
            // buyer or provider: who wrote it.
            $table->string('side', 8);
            // arrived, missing, broken: the buyer at the end.
            $table->string('result', 10)->nullable();
            $table->string('result_note', 200)->nullable();
            $table->timestamps();

            $table->index(['service_goods_list_id', 'position']);
        });

        Schema::create('service_compensations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('complaint_id')->constrained('complaints')->restrictOnDelete();
            // The first booking: one sum for a job, whichever visit it was about.
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->restrictOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('amount_paisa');
            // What the rules allowed on that day, and from what.
            $table->bigInteger('limit_paisa');
            $table->bigInteger('bill_paisa');
            $table->string('reason', 500);
            // decided, paid, cancelled.
            $table->string('state', 10)->default('decided');
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at');
            // Whose hand the money came from: hisabdali (then it is a due of the provider in the seller's ledger) or provider.
            $table->string('paid_from', 10)->nullable();
            $table->string('method', 10)->nullable();
            $table->string('reference', 60)->nullable();
            $table->foreignUuid('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_why', 300)->nullable();
            $table->timestamps();

            $table->index('complaint_id');
            $table->index(['state', 'decided_at']);
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_warranty_claims ADD CONSTRAINT service_warranty_claims_state_check CHECK (state IN ('asked', 'visit', 'refused', 'late', 'called_off', 'gone', 'taken_back') AND no > 0)");
            // One question at a time for a job; and those that wait are found quickly by the clock.
            DB::statement("CREATE UNIQUE INDEX service_warranty_claims_one_open ON service_warranty_claims (service_booking_id) WHERE state = 'asked'");
            DB::statement("CREATE INDEX service_warranty_claims_due ON service_warranty_claims (answer_by) WHERE state = 'asked'");
            DB::statement("ALTER TABLE service_goods_lists ADD CONSTRAINT service_goods_lists_state_check CHECK (state IN ('draft', 'agreed') AND (state = 'draft' OR (buyer_agreed_at IS NOT NULL AND provider_agreed_at IS NOT NULL AND agreed_at IS NOT NULL)))");
            DB::statement("ALTER TABLE service_goods_lines ADD CONSTRAINT service_goods_lines_check CHECK (quantity > 0 AND state IN ('good', 'used', 'marked', 'broken') AND side IN ('buyer', 'provider') AND (value_paisa IS NULL OR value_paisa >= 0) AND (result IS NULL OR result IN ('arrived', 'missing', 'broken')))");
            DB::statement("ALTER TABLE service_compensations ADD CONSTRAINT service_compensations_check CHECK (state IN ('decided', 'paid', 'cancelled') AND amount_paisa > 0 AND amount_paisa <= limit_paisa AND (state <> 'paid' OR (paid_from IN ('hisabdali', 'provider') AND paid_at IS NOT NULL AND reference IS NOT NULL)))");
            DB::statement("CREATE UNIQUE INDEX service_compensations_once ON service_compensations (service_booking_id) WHERE state <> 'cancelled'");
        }
    }

    public function down(): void
    {
        foreach (['service_compensations', 'service_goods_lines', 'service_goods_lists', 'service_warranty_photos', 'service_warranty_claims'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('service_options', fn (Blueprint $table) => $table->dropColumn('goods_list'));
        Schema::table('service_categories', fn (Blueprint $table) => $table->dropColumn('goods_list'));
        // Free visits stay as bookings of their own, at no price.
        Schema::table('service_bookings', fn (Blueprint $table) => $table->dropConstrainedForeignId('parent_id'));
    }
};
