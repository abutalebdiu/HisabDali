<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M81.12 Ratings of services, both ways, and what counts against somebody.
 *
 * service_ratings: one of the buyer and one of the provider for each job that
 * was done. Neither side sees the other's before opened_at. service_marks: a
 * provider that did not come or called off, a buyer who was not at home or
 * cancelled late; one for each asking at most. service_standing_steps: what
 * came of it for the provider (a word, training, a pause of new bookings, a
 * stop until HisabDali looked). Added by hand (batch 24).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_ratings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            // Who wrote it: buyer (about the provider) or provider (about the buyer).
            $table->string('side', 10);
            $table->foreignUuid('service_provider_id')->constrained('service_providers')->cascadeOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->foreignUuid('service_item_id')->constrained('service_items')->restrictOnDelete();
            // The buyer, whoever wrote it.
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('written_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('stars');
            // A list of ready words: keys of lang service_rating.words.<side>.
            $table->jsonb('words')->default('[]');
            // Only the buyer writes free words; nobody writes any about a buyer.
            $table->string('body', 300)->nullable();
            // What everybody sees of the buyer: the first name and the district.
            $table->string('shown_name', 60)->default('');
            $table->string('district', 40)->nullable();
            $table->timestamp('written_at');
            $table->timestamp('changed_at')->nullable();
            // What stood there before a change, for HisabDali only: a list of {stars, words, body, at}.
            $table->jsonb('earlier')->default('[]');
            // From then on both read it: when both gave one, or when the time is over.
            $table->timestamp('opened_at')->nullable();
            // The provider's one answer.
            $table->string('answer', 500)->nullable();
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            // The provider asked HisabDali to look at it, once: open, kept or hidden.
            $table->string('report_state', 10)->nullable();
            $table->string('report_reason', 20)->nullable();
            $table->string('report_note', 500)->nullable();
            $table->foreignUuid('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reported_at')->nullable();
            // HisabDali's last decision; hidden_reason only while it is hidden.
            $table->timestamp('hidden_at')->nullable();
            $table->string('hidden_reason', 20)->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();

            $table->unique(['service_booking_id', 'side']);
            $table->index(['service_provider_id', 'side', 'opened_at']);
            $table->index(['service_item_id', 'side', 'opened_at']);
            $table->index(['user_id', 'side']);
            $table->index(['report_state', 'reported_at']);
        });

        Schema::create('service_marks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // One asking makes one mark at most, whoever presses how often.
            $table->foreignUuid('service_booking_ask_id')->unique()->constrained('service_booking_asks')->cascadeOnDelete();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            // Whom it counts against: provider or buyer.
            $table->string('side', 10);
            // no_show, called_off (provider); absent, late_cancel (buyer).
            $table->string('kind', 12);
            $table->foreignUuid('service_provider_id')->nullable()->constrained('service_providers')->nullOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('weight')->default(1);
            // counted; excused (the buyer had asked for it, says the provider, and the buyer did not say otherwise); taken (HisabDali took it away).
            $table->string('state', 10)->default('counted');
            // The buyer said that they had not asked for it.
            $table->timestamp('denied_at')->nullable();
            $table->string('objection', 300)->nullable();
            $table->foreignUuid('objected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('objected_at')->nullable();
            $table->string('decision_note', 300)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('created_at');

            $table->index(['service_provider_id', 'side', 'created_at']);
            $table->index(['user_id', 'side', 'created_at']);
            $table->index('service_booking_id');
        });

        Schema::create('service_standing_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_provider_id')->constrained('service_providers')->cascadeOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            // warning, training, pause (until a day), stop (until HisabDali ends it).
            $table->string('kind', 10);
            // marks (not coming, calling off), rating (too few stars), admin (somebody of HisabDali).
            $table->string('why', 10);
            $table->foreignUuid('service_mark_id')->nullable()->constrained('service_marks')->nullOnDelete();
            // The stars that led to it.
            $table->decimal('rating_avg', 3, 2)->nullable();
            $table->unsignedInteger('rating_count')->nullable();
            // An admin's words, which the provider reads.
            $table->string('note', 500)->nullable();
            $table->foreignUuid('begun_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('begun_at');
            $table->timestamp('until')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->foreignUuid('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('end_note', 500)->nullable();
            // What it rested on was taken away: it does not lead to the next step.
            $table->boolean('void')->default(false);

            $table->index(['service_provider_id', 'begun_at']);
            $table->index(['kind', 'ended_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_ratings ADD CONSTRAINT service_ratings_side_check CHECK (side IN ('buyer', 'provider') AND stars BETWEEN 1 AND 5 AND (side = 'buyer' OR body IS NULL))");
            DB::statement("ALTER TABLE service_ratings ADD CONSTRAINT service_ratings_report_check CHECK (report_state IS NULL OR (report_state IN ('open', 'kept', 'hidden') AND report_reason IS NOT NULL AND reported_at IS NOT NULL))");
            // Never hidden without a reason.
            DB::statement('ALTER TABLE service_ratings ADD CONSTRAINT service_ratings_hidden_check CHECK ((hidden_at IS NULL) = (hidden_reason IS NULL) AND (hidden_at IS NULL OR decision_note IS NOT NULL))');
            DB::statement('ALTER TABLE service_ratings ADD CONSTRAINT service_ratings_answer_check CHECK ((answer IS NULL) = (answered_at IS NULL))');
            DB::statement('CREATE INDEX service_ratings_closed ON service_ratings (written_at) WHERE opened_at IS NULL');
            DB::statement("ALTER TABLE service_marks ADD CONSTRAINT service_marks_kind_check CHECK (((side = 'provider' AND kind IN ('no_show', 'called_off')) OR (side = 'buyer' AND kind IN ('absent', 'late_cancel'))) AND state IN ('counted', 'excused', 'taken') AND (state <> 'taken' OR decision_note IS NOT NULL))");
            DB::statement("ALTER TABLE service_standing_steps ADD CONSTRAINT service_standing_steps_kind_check CHECK (kind IN ('warning', 'training', 'pause', 'stop') AND why IN ('marks', 'rating', 'admin') AND (kind <> 'pause' OR until IS NOT NULL))");
            DB::statement("CREATE INDEX service_standing_steps_running ON service_standing_steps (service_provider_id) WHERE ended_at IS NULL AND kind IN ('pause', 'stop')");
        }
    }

    public function down(): void
    {
        foreach (['service_standing_steps', 'service_marks', 'service_ratings'] as $table) {
            Schema::dropIfExists($table);
        }

        if (Schema::hasColumn('service_providers', 'rating_count')) {
            DB::table('service_providers')->update(['rating_avg' => null, 'rating_count' => 0]);
        }
    }
};
