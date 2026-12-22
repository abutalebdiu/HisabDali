<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M26.09 The security test before real money: each run with everything it
 * found, and the points a person signs (agreement, legal answer, outside
 * test ...). Rows are only added; a run can end before its time and a
 * signature can be taken back. Added by hand (batch 16).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_security_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // admin (the page) or command (hisab:payment-check).
            $table->string('source', 10);
            $table->foreignUuid('run_by')->nullable()->constrained('users')->nullOnDelete();
            // Every "must" is green and signed.
            $table->boolean('passed')->default(false);
            $table->unsignedSmallInteger('musts')->default(0);
            $table->unsignedSmallInteger('failed')->default(0);
            // [{key, gateway, must, ok, values}]
            $table->jsonb('findings');
            // gateway key => a print of its keys, mode and address that day, for those that may take real money.
            $table->jsonb('gateways');
            $table->timestamp('valid_until')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('ended_why', 30)->nullable();
            $table->timestamps();

            $table->index(['created_at']);
            $table->index(['ended_at', 'valid_until']);
        });

        Schema::create('payment_security_signs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('point', 20);
            // Some points are signed for each payment company.
            $table->string('gateway', 20)->nullable();
            $table->date('done_on');
            $table->string('note', 500);
            $table->foreignUuid('signed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->foreignUuid('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('withdraw_note', 300)->nullable();
            $table->timestamps();

            $table->index(['point', 'gateway', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payment_security_runs ADD CONSTRAINT payment_security_runs_check CHECK (source IN ('admin', 'command') AND (ended_at IS NULL) = (ended_why IS NULL) AND (NOT passed OR (failed = 0 AND valid_until IS NOT NULL)) AND jsonb_typeof(gateways) = 'object')");
            DB::statement('ALTER TABLE payment_security_signs ADD CONSTRAINT payment_security_signs_check CHECK ((withdrawn_at IS NULL) = (withdraw_note IS NULL))');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_security_signs');
        Schema::dropIfExists('payment_security_runs');
    }
};
