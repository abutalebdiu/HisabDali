<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M36.07 AI usage per business and month (SRS R1 Part 5b M36.07; Part 1
 * §5.3 H "ai_usage_monthly"). Added by hand. One row per business and
 * calendar month in Asia/Dhaka, made on the first reservation of the month
 * (FR-M36.07-13); a month with no calls has no row.
 *
 *  - requests: drafts counted against the limit (a failure is reserved and
 *    then given back, BR-M36.07-01); requests_failed and requests_blocked;
 *  - limit_requests: the effective limit at the last reservation;
 *  - tokens and cost (USD, 6 decimals; paisa at the dollar rate), failures
 *    included (FR-M36.07-06);
 *  - warned_80_at / warned_100_at: each warning once per business-month.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage_monthly', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->date('month');
            $table->integer('requests')->default(0);
            $table->integer('requests_failed')->default(0);
            $table->integer('requests_blocked')->default(0);
            $table->integer('limit_requests')->default(0);
            $table->bigInteger('input_tokens')->default(0);
            $table->bigInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 14, 6)->default(0);
            $table->bigInteger('cost_paisa')->default(0);
            $table->timestamp('warned_80_at')->nullable();
            $table->timestamp('warned_100_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'month']);
            $table->index('month');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ai_usage_monthly ADD CONSTRAINT ai_usage_monthly_counts_check CHECK (requests >= 0 AND requests_failed >= 0 AND requests_blocked >= 0 AND limit_requests >= 0)');
            DB::statement('ALTER TABLE ai_usage_monthly ADD CONSTRAINT ai_usage_monthly_month_check CHECK (EXTRACT(DAY FROM month) = 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_monthly');
    }
};
