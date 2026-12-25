<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M54.02, M54.03 The days a manager has checked, the meals of each member of a
 * day, what a meal of each kind counts from which month on, and whose turn
 * the bazar is. A meal row on a day nobody has checked is only what somebody
 * wants to eat; it counts once the day is checked. Added by hand (batch 33).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mess_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->timestamp('checked_at');
            $table->foreignUuid('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'day']);
        });

        Schema::create('mess_meals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('member_id')->constrained('mess_members')->cascadeOnDelete();
            $table->date('day');
            // Meals in hundredths (1 meal = 100), own and of guests.
            foreach (['breakfast', 'lunch', 'dinner', 'guest_breakfast', 'guest_lunch', 'guest_dinner'] as $kind) {
                $table->smallInteger($kind)->default(0);
            }
            $table->foreignUuid('written_by')->nullable()->constrained('users')->nullOnDelete();
            // The member wrote it himself on his own page.
            $table->boolean('by_self')->default(false);
            $table->timestamps();
            $table->unique(['member_id', 'day']);
            $table->index(['business_id', 'day']);
        });

        // What one meal of each kind counts, from a month on, so that months gone by never move.
        Schema::create('mess_day_counts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('month', 7);
            $table->jsonb('counts');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'month']);
        });

        Schema::create('mess_turns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('member_id')->constrained('mess_members')->cascadeOnDelete();
            $table->date('from_on');
            $table->date('until_on');
            $table->timestamp('done_at')->nullable();
            $table->foreignUuid('done_by')->nullable()->constrained('users')->nullOnDelete();
            // The evening notice went out for the turn that begins on this day with this member.
            $table->timestamp('told_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'from_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE mess_turns ADD CONSTRAINT mess_turns_days_check CHECK (until_on >= from_on)');
            DB::statement('ALTER TABLE mess_meals ADD CONSTRAINT mess_meals_not_below_check CHECK (LEAST(breakfast, lunch, dinner, guest_breakfast, guest_lunch, guest_dinner) >= 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mess_turns');
        Schema::dropIfExists('mess_day_counts');
        Schema::dropIfExists('mess_meals');
        Schema::dropIfExists('mess_days');
    }
};
