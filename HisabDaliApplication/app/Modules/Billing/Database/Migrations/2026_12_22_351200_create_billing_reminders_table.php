<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M32.12, M32.06 One row per reminder sent to an owner about the trial or
 * the fee. Written by hand. The unique key makes every step go out once for
 * one end date, however often the job runs; a longer trial has another end
 * date, so its reminders start again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 20);
            // The day it is about (trial end, last day of the extra time, first day of a new price).
            $table->date('for_date');
            $table->smallInteger('step')->default(0);
            $table->boolean('in_app')->default(false);
            // HisabDali's own SMS: none, sent or failed. The text and the number are not kept.
            $table->string('sms_status', 10)->default('none');
            $table->smallInteger('sms_segments')->default(0);
            $table->string('sms_error', 100)->nullable();
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['business_id', 'kind', 'for_date', 'step'], 'billing_reminders_once');
            $table->index('sent_at');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE billing_reminders ADD CONSTRAINT billing_reminders_sms_check CHECK (sms_status IN ('none', 'sent', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_reminders');
    }
};
