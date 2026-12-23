<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M35.04 What people write to the owner from the page behind a QR code, the
 * lines of both sides, whom the owner does not want to hear any more, and
 * what was reported to HisabDali. Written only by QrMessages,
 * QrMessageBlocks and QrMessageReports. Added by hand (batch 23).
 *
 * Who wrote stays hidden from the business: user_id and network_hash are
 * never on its pages, in its copy of data or in its audit log. A line of the
 * sender cannot name anybody (check below).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qr_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('qr_code_id')->constrained('qr_codes')->cascadeOnDelete();
            // The record of the code, so that a new sticker of the same vehicle is the same vehicle; its name as the sender read it.
            $table->string('kind', 10);
            $table->uuid('subject_id');
            $table->string('subject_name', 200);
            $table->string('topic', 12);
            // Only for a complaint about a vehicle: the day it is about.
            $table->date('happened_on')->nullable();
            // SHA-256 of the private link; the link itself is kept nowhere.
            $table->char('token_hash', 64)->unique();
            // For HisabDali only: the account when the sender was signed in, and the network of that day.
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->char('network_hash', 64)->nullable();
            // The number the sender gave of their own will, for the owner to call back.
            $table->text('mobile_enc')->nullable();
            $table->string('mobile_last4', 4)->nullable();
            $table->string('state', 10)->default('open');
            $table->unsignedInteger('last_no')->default(0);
            $table->string('last_side', 10)->nullable();
            $table->timestamp('last_at');
            $table->unsignedInteger('owner_unread')->default(0);
            $table->unsignedInteger('sender_unread')->default(0);
            $table->timestamp('closed_at')->nullable();
            // Empty when it was closed by itself.
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'last_at']);
            $table->index(['business_id', 'kind', 'subject_id']);
            $table->index(['qr_code_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index(['network_hash', 'created_at']);
            $table->index(['state', 'closed_at']);
        });

        Schema::create('qr_message_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('qr_message_id')->constrained('qr_messages')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedInteger('line_no');
            $table->string('side', 10);
            // Who of the business answered; the sender does not see it.
            $table->foreignUuid('written_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body')->nullable();
            $table->string('photo_path', 200)->nullable();
            // What the reader should be careful with (AdWarnings): advance, code, link, number.
            $table->jsonb('warnings')->nullable();
            $table->timestamp('created_at');

            $table->unique(['qr_message_id', 'line_no']);
        });

        Schema::create('qr_message_blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Empty: HisabDali stopped this one from writing to anybody.
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('qr_message_id')->nullable()->constrained('qr_messages')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->char('network_hash', 64)->nullable();
            $table->foreignUuid('made_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index('user_id');
            $table->index('network_hash');
        });

        Schema::create('qr_message_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('qr_message_id')->constrained('qr_messages')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 10);
            $table->string('note', 500)->nullable();
            $table->string('state', 10)->default('open');
            $table->string('result', 10)->nullable();
            $table->string('answer', 500)->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['state', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE qr_messages ADD CONSTRAINT qr_messages_kind_check CHECK (kind IN ('business', 'asset'))");
            DB::statement("ALTER TABLE qr_messages ADD CONSTRAINT qr_messages_state_check CHECK ((state = 'open' AND closed_at IS NULL) OR (state = 'closed' AND closed_at IS NOT NULL))");
            DB::statement("ALTER TABLE qr_message_lines ADD CONSTRAINT qr_message_lines_side_check CHECK (side = 'owner' OR (side = 'sender' AND written_by IS NULL))");
            DB::statement("ALTER TABLE qr_message_reports ADD CONSTRAINT qr_message_reports_state_check CHECK ((state = 'open' AND result IS NULL) OR (state = 'closed' AND result IS NOT NULL))");
            // One block of the business and one of HisabDali for each message; one open report.
            DB::statement('CREATE UNIQUE INDEX qr_message_blocks_one ON qr_message_blocks (qr_message_id, (business_id IS NULL)) WHERE qr_message_id IS NOT NULL');
            DB::statement("CREATE UNIQUE INDEX qr_message_reports_one_open ON qr_message_reports (qr_message_id) WHERE state = 'open'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_message_reports');
        Schema::dropIfExists('qr_message_blocks');
        Schema::dropIfExists('qr_message_lines');
        Schema::dropIfExists('qr_messages');
    }
};
