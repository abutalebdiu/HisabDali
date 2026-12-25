<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M54.06 Who runs a mess, one row for each time: a member, or the owner of
 * the mess (member_id empty). "data_enc" is the paper of the day it was handed
 * over: what the books said, what was counted, who got or owed how much, and
 * the words, all in one encrypted piece. Written by MessPeople\Support\Managers
 * only. Added by hand (batch 33).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mess_managers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('member_id')->nullable()->constrained('mess_members')->restrictOnDelete();
            $table->date('from_on');
            // The last day; the day of the handover belongs to both. null = runs the mess now.
            $table->date('until_on')->nullable();
            // Who handed over: a member, or the owner when empty.
            $table->foreignUuid('from_member_id')->nullable()->constrained('mess_members')->restrictOnDelete();
            $table->text('data_enc')->nullable();
            $table->foreignUuid('handed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->foreignUuid('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('form_key')->nullable();
            $table->timestamps();
            $table->index(['business_id', 'from_on']);
            $table->unique(['business_id', 'form_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE mess_managers ADD CONSTRAINT mess_managers_days_check CHECK (until_on IS NULL OR until_on >= from_on)');
            // One manager at a time.
            DB::statement('CREATE UNIQUE INDEX mess_managers_one_now ON mess_managers (business_id) WHERE until_on IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mess_managers');
    }
};
