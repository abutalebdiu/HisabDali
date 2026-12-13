<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M36.01 AI call log (SRS R1 Part 5b BR-M36.01-12; the batch-7 stand-in for
 * ai_requests). One row for every call that passed checks 1 to 5 and was not
 * refused by the per-user minute limit (FR-M36.01-17). Added by hand.
 *
 *  - Only MASKED text is kept (masked_input, masked_output; FR-M36.01-07),
 *    and only for ai.log_days (90); AiCalls::purgeText() clears it later.
 *    masked_input_hash (sha256 of the masked input) stays for repeat checks.
 *    masked_counts holds counts per kind, never the values.
 *  - status: ok (the provider answered; "drafted" in the SRS), failed (with
 *    error) or blocked_limit (business month, user day or platform budget).
 *  - refunded: the reserved request was given back to the month (M36.07).
 *  - month: the usage month the call counted in (Asia/Dhaka), so a call
 *    reserved at 23:59 on the 31st settles on that month.
 *  - (user_id, client_request_id) unique: a repeat within 24 hours is a replay.
 *  - cost_usd NULL when no price is set (FR-M36.01-19); cost_paisa at the
 *    dollar rate of the settings, 0 when no rate. Never posted to a ledger.
 *  - business_id cascades: the rows go with a purged closed business (M26.06).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_calls', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('feature', 40);
            $table->foreignUuid('prompt_id')->nullable()->constrained('ai_prompts')->restrictOnDelete();
            $table->string('prompt_key', 40)->nullable();
            $table->integer('prompt_version')->nullable();
            $table->string('provider', 20);
            $table->string('model', 100)->nullable();
            $table->string('status', 15);
            $table->string('error', 40)->nullable();
            $table->uuid('client_request_id')->nullable();
            $table->integer('input_tokens')->default(0);
            $table->integer('output_tokens')->default(0);
            $table->decimal('cost_usd', 14, 6)->nullable();
            $table->bigInteger('cost_paisa')->default(0);
            $table->integer('latency_ms')->nullable();
            $table->boolean('refunded')->default(false);
            $table->string('masked_input_hash', 64)->nullable();
            $table->text('masked_input')->nullable();
            $table->text('masked_output')->nullable();
            $table->jsonb('masked_counts')->default('{}');
            $table->date('month');
            $table->timestamp('text_purged_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index(['feature', 'created_at']);
            $table->index('created_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ai_calls ADD CONSTRAINT ai_calls_status_check CHECK (status IN ('ok', 'failed', 'blocked_limit'))");
            DB::statement("ALTER TABLE ai_calls ADD CONSTRAINT ai_calls_error_check CHECK ((status = 'ok') = (error IS NULL))");
            DB::statement('ALTER TABLE ai_calls ADD CONSTRAINT ai_calls_tokens_check CHECK (input_tokens >= 0 AND output_tokens >= 0 AND cost_paisa >= 0)');
            DB::statement("ALTER TABLE ai_calls ADD CONSTRAINT ai_calls_counts_check CHECK (jsonb_typeof(masked_counts) = 'object')");
            DB::statement('CREATE UNIQUE INDEX ai_calls_user_request_unique ON ai_calls (user_id, client_request_id) WHERE client_request_id IS NOT NULL');
        } else {
            Schema::table('ai_calls', fn (Blueprint $table) => $table->unique(['user_id', 'client_request_id']));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_calls');
    }
};
