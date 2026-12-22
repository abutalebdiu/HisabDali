<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M32.07 AI drafts of the month paid with credit, beside the free ones
 * (ai_usage_monthly.requests, M36.07): a draft above the free limit is
 * counted here and never in "requests". Added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_usage_monthly', function (Blueprint $table) {
            $table->integer('credit_requests')->default(0);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ai_usage_monthly ADD CONSTRAINT ai_usage_monthly_credit_check CHECK (credit_requests >= 0)');
        }
    }

    public function down(): void
    {
        Schema::table('ai_usage_monthly', function (Blueprint $table) {
            $table->dropColumn('credit_requests');
        });
    }
};
