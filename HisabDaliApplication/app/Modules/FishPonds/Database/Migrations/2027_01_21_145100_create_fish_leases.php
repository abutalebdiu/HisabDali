<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M85.01 The lease of one or several ponds (batch 47): from whom, from when
 * to when, how much, how often. Its days are one lease_due schedule
 * (Farm\Support\LeaseTerms); what was paid is in the books only (expense
 * vouchers with meta.fish_lease). Written by
 * App\Modules\FishPonds\Support\Leases only. Added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fish_leases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->uuid('form_key');
            // The owner of the pond.
            $table->foreignUuid('party_id')->constrained('parties');
            $table->date('from_on');
            $table->date('to_on')->nullable();
            // whole_term, yearly, half_yearly or monthly; paid in advance or in_arrears (LeaseTerms).
            $table->string('freq', 12);
            $table->string('timing', 12);
            // For one period, all ponds together.
            $table->bigInteger('amount_paisa');
            // The first day that is still to be paid; what was paid before is not in these books.
            $table->date('first_due_on');
            $table->smallInteger('remind_days')->default(7);
            $table->string('note', 500)->nullable();
            // running, returned (the pond was given back), renewed (a new lease followed), cancelled (written by mistake).
            $table->string('state', 10)->default('running');
            $table->date('ended_on')->nullable();
            $table->uuid('renewed_from_id')->nullable();
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            // The day the news of the end was sent.
            $table->date('end_told_on')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'to_on']);
        });

        Schema::table('fish_leases', fn (Blueprint $table) => $table->foreign('renewed_from_id')->references('id')->on('fish_leases')->nullOnDelete());

        Schema::create('fish_lease_ponds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('fish_lease_id')->constrained('fish_leases')->cascadeOnDelete();
            $table->foreignUuid('livestock_unit_id')->constrained('livestock_units');
            // Size in শতাংশ on the day the lease was written, and its part of the money of one period: together exactly amount_paisa.
            $table->decimal('area_dec', 12, 4)->nullable();
            $table->bigInteger('amount_paisa');
            // The id of the pond while the lease runs: a pond has one lease at a time.
            $table->uuid('running_pond_id')->nullable()->unique();
            $table->timestamps();
            $table->unique(['fish_lease_id', 'livestock_unit_id']);
            $table->index('livestock_unit_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE fish_leases ADD CONSTRAINT fish_leases_check CHECK (amount_paisa > 0 AND freq IN ('whole_term', 'yearly', 'half_yearly', 'monthly') AND timing IN ('advance', 'in_arrears') AND state IN ('running', 'returned', 'renewed', 'cancelled') AND (to_on IS NULL OR to_on >= from_on))");
            DB::statement('ALTER TABLE fish_lease_ponds ADD CONSTRAINT fish_lease_ponds_check CHECK (amount_paisa >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fish_lease_ponds');
        Schema::dropIfExists('fish_leases');
    }
};
