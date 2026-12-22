<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M01.01 What was sent with a code, for the daily limit, the cost and
 * support: never the code itself, and the number only as a hash and its last
 * four digits. The code waits as an HMAC in the cache (AccountSecurity Otp).
 * Written only by App\Modules\AccountSecurity\Support\CodeSms. Added by hand
 * (batch 19).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // code or notice (a security notice, not counted in the daily limit of codes).
            $table->string('kind', 10)->default('code');
            $table->string('purpose', 30);
            $table->char('mobile_hash', 64);
            $table->string('mobile_last4', 4)->nullable();
            $table->string('state', 10);
            $table->smallInteger('segments')->default(1);
            $table->string('gateway', 20);
            $table->string('reason', 60)->nullable();
            $table->timestamp('created_at');

            $table->index(['created_at', 'kind', 'state']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE otp_requests ADD CONSTRAINT otp_requests_check CHECK (state IN ('sent', 'failed') AND kind IN ('code', 'notice'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_requests');
    }
};
