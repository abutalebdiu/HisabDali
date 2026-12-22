<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M34.02 The log of expiry reminders. Added by hand (batch 11).
 *
 * One row per paper, last day and step (30, 7, 1 days before; 0 = it has
 * ended). The unique key is what stops a second reminder, whatever happens
 * to the job; a new last day starts the steps again. The row keeps what
 * went out: people told in the app, e-mails, and the business's SMS.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_reminders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('document_id')->constrained('documents')->cascadeOnDelete();
            $table->date('expires_on');
            $table->smallInteger('step');
            $table->date('run_on');
            // Whole days left on the day it went out; below 0 when the paper had ended.
            $table->smallInteger('days_left');
            $table->smallInteger('told')->default(0);
            $table->smallInteger('emails')->default(0);
            // sent, failed, no_balance or null (SMS is off).
            $table->string('sms_status', 20)->nullable();
            $table->uuid('sms_message_id')->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'expires_on', 'step']);
            $table->index(['business_id', 'run_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_reminders');
    }
};
