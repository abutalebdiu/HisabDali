<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M36.05 The day a customer said they would pay, so nobody is reminded before
 * it and those who did not keep it come first. Only the newest one of a
 * customer counts; closed_at marks the ones before it and those taken back.
 * Added by hand (batch 15).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dues_promises', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->date('promised_on');
            // How much they said; null = all of it.
            $table->bigInteger('amount_paisa')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'party_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX dues_promises_one_open ON dues_promises (business_id, party_id) WHERE closed_at IS NULL');
            DB::statement('ALTER TABLE dues_promises ADD CONSTRAINT dues_promises_amount_check CHECK (amount_paisa IS NULL OR amount_paisa > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dues_promises');
    }
};
