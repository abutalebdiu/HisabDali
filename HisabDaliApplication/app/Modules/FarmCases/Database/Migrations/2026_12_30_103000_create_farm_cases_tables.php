<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M27.04 Questions of farmers to an expert. Added by hand (batch 25).
 *
 *  - farm_cases: one question. state: sent, taken, asked_back, answered,
 *    closed, withdrawn. district and upazila only, never an address or a
 *    number. due_at: until when an expert should have written; empty while
 *    it is the farmer's turn. helped and outcome: what the farmer said at
 *    the end and some days later (asked once: outcome_asked_at).
 *  - farm_case_messages: what both sides wrote; kind note is among experts
 *    and never shown to the farmer.
 *  - farm_case_entries: the checked entries an expert linked to a message;
 *    a dose comes only out of these.
 *  - farm_case_photos: pictures on the private disk, gone some months after
 *    the end.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('farm_cases', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('crop_id')->constrained('crops')->restrictOnDelete();
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->nullOnDelete();
            $table->foreignUuid('crop_photo_id')->nullable()->constrained('crop_photos')->nullOnDelete();
            $table->string('plant_part', 20)->nullable();
            $table->smallInteger('began_days')->nullable();
            $table->decimal('area_dec', 12, 4)->nullable();
            $table->integer('crop_days')->nullable();
            $table->string('district', 30)->nullable();
            $table->string('upazila', 80)->nullable();
            $table->string('tried', 500)->nullable();
            $table->string('state', 20)->default('sent');
            $table->boolean('see_somebody')->default(false);
            $table->foreignUuid('expert_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('late_told_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('last_at');
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_by', 10)->nullable();
            $table->string('helped', 10)->nullable();
            $table->timestamp('outcome_asked_at')->nullable();
            $table->string('outcome', 500)->nullable();
            $table->timestamp('outcome_at')->nullable();
            $table->timestamp('photos_gone_at')->nullable();
            $table->integer('last_no')->default(0);
            $table->uuid('form_key');
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state']);
            $table->index(['state', 'due_at']);
            $table->index(['expert_id', 'state']);
        });

        Schema::create('farm_case_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farm_case_id')->constrained('farm_cases')->cascadeOnDelete();
            $table->integer('no');
            $table->string('side', 10);
            $table->string('kind', 12);
            $table->text('body')->nullable();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('form_key')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['farm_case_id', 'no']);
            $table->unique(['farm_case_id', 'form_key']);
        });

        Schema::create('farm_case_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farm_case_message_id')->constrained('farm_case_messages')->cascadeOnDelete();
            $table->smallInteger('position')->default(1);
            $table->string('entry_key', 120);
            $table->string('name', 200);

            $table->unique(['farm_case_message_id', 'entry_key']);
        });

        Schema::create('farm_case_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('farm_case_id')->constrained('farm_cases')->cascadeOnDelete();
            $table->foreignUuid('farm_case_message_id')->constrained('farm_case_messages')->cascadeOnDelete();
            $table->string('path', 200);
            $table->integer('size_bytes')->default(0);
            $table->timestamp('created_at')->nullable();
        });

        Schema::table('farm_case_photos', fn (Blueprint $table) => $table->index('farm_case_id'));

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE farm_cases ADD CONSTRAINT farm_cases_state_check CHECK (state IN ('sent', 'taken', 'asked_back', 'answered', 'closed', 'withdrawn'))");
            DB::statement("ALTER TABLE farm_cases ADD CONSTRAINT farm_cases_helped_check CHECK (helped IS NULL OR helped IN ('yes', 'partly', 'no'))");
            DB::statement("ALTER TABLE farm_case_messages ADD CONSTRAINT farm_case_messages_side_check CHECK ((side = 'farmer' AND kind IN ('question', 'reply')) OR (side = 'expert' AND kind IN ('answer', 'ask_back', 'note')))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('farm_case_photos');
        Schema::dropIfExists('farm_case_entries');
        Schema::dropIfExists('farm_case_messages');
        Schema::dropIfExists('farm_cases');
    }
};
