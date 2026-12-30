<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M36.01, M80.17 An AI call that HisabDali pays for a person who has no
 * business: ai_calls.business_id may be empty, and such calls are counted in
 * ai_person_usage, one row for each person and day (Asia/Dhaka). A month of
 * a person and a day of everybody are sums of these rows. Written only by
 * App\Modules\Ai\Support\AiPersonUsage. Added by hand (batch 48).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_calls', fn (Blueprint $table) => $table->uuid('business_id')->nullable()->change());

        Schema::create('ai_person_usage', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Empty when the person is gone; the cost still counts in the budget.
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('day');
            $table->integer('requests')->default(0);
            $table->integer('requests_failed')->default(0);
            $table->integer('requests_blocked')->default(0);
            $table->bigInteger('input_tokens')->default(0);
            $table->bigInteger('output_tokens')->default(0);
            $table->decimal('cost_usd', 14, 6)->default(0);
            $table->bigInteger('cost_paisa')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'day']);
            $table->index('day');
        });

        DB::statement('ALTER TABLE ai_person_usage ADD CONSTRAINT ai_person_usage_counts_check CHECK (requests >= 0 AND requests_failed >= 0 AND requests_blocked >= 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_person_usage');
        DB::table('ai_calls')->whereNull('business_id')->delete();
        Schema::table('ai_calls', fn (Blueprint $table) => $table->uuid('business_id')->nullable(false)->change());
    }
};
