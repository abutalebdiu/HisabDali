<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M81.06, M81.07 The buyer's codes at the start and the end of a job, and quotes: labour and parts on lines of their own. Added by hand (batch 23). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_job_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            // start or finish.
            $table->string('kind', 6);
            // Encrypted; only the buyer's own page shows it; gone when the step is done.
            $table->text('code')->nullable();
            $table->smallInteger('wrong_tries')->default(0);
            $table->timestamp('used_at')->nullable();
            // The step was taken without the code: one of the short list, words, and who said so.
            $table->string('skipped_key', 20)->nullable();
            $table->string('skipped_why', 250)->nullable();
            $table->foreignUuid('skipped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['service_booking_id', 'kind']);
        });

        Schema::create('service_quotes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            // 1, 2, 3 … within the booking; a later one may be for more work.
            $table->smallInteger('no');
            // sent, approved, refused, taken_back (by the provider), lapsed (the job ended without an answer).
            $table->string('state', 10)->default('sent');
            $table->bigInteger('labour_paisa')->default(0);
            $table->bigInteger('parts_paisa')->default(0);
            $table->bigInteger('total_paisa');
            $table->string('note', 500)->nullable();
            $table->timestamp('sent_at');
            $table->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('answered_at')->nullable();
            $table->foreignUuid('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('answer_note', 250)->nullable();
            $table->uuid('form_key')->unique();
            $table->timestamps();

            $table->unique(['service_booking_id', 'no']);
        });

        Schema::create('service_quote_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_quote_id')->constrained('service_quotes')->cascadeOnDelete();
            // labour or part.
            $table->string('kind', 10);
            $table->string('name', 100);
            $table->string('unit', 30)->nullable();
            $table->decimal('qty', 10, 3)->default(1);
            $table->bigInteger('unit_paisa');
            $table->bigInteger('amount_paisa');
            // Taken from the provider's list of prices; or a thing in its own stock (M81.11 takes it out when the job is done).
            $table->foreignUuid('service_rate_id')->nullable()->constrained('service_rates')->nullOnDelete();
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->smallInteger('position')->default(0);

            $table->index(['service_quote_id', 'position']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_job_codes ADD CONSTRAINT service_job_codes_kind_check CHECK (kind IN ('start', 'finish'))");
            DB::statement("ALTER TABLE service_quotes ADD CONSTRAINT service_quotes_state_check CHECK (state IN ('sent', 'approved', 'refused', 'taken_back', 'lapsed') AND total_paisa = labour_paisa + parts_paisa AND total_paisa > 0 AND labour_paisa >= 0 AND parts_paisa >= 0)");
            // One waits for the buyer at a time.
            DB::statement("CREATE UNIQUE INDEX service_quotes_sent_once ON service_quotes (service_booking_id) WHERE state = 'sent'");
            DB::statement("ALTER TABLE service_quote_lines ADD CONSTRAINT service_quote_lines_check CHECK (kind IN ('labour', 'part') AND qty > 0 AND unit_paisa >= 0 AND amount_paisa >= 0)");
        }
    }

    public function down(): void
    {
        foreach (['service_quote_lines', 'service_quotes', 'service_job_codes'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
