<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M27.01 Pictures of a sick plant and the first idea about them. Added by
 * hand (batch 25).
 *
 *  - crop_photos: one look at a plant. state: waiting (the AI is looking),
 *    guessed, none (the AI knows none of the entries), bad_picture, no_ai
 *    (not asked, switched off or it failed; ai_error says why). guesses: up
 *    to three {key, sure, seen}; key is the stable key of an entry of
 *    FarmKnowledge. outcome: what the farmer said after comparing the signs.
 *  - crop_photo_files: the pictures, drawn again without place and phone, on
 *    the private disk.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crop_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('crop_id')->constrained('crops')->restrictOnDelete();
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->nullOnDelete();
            $table->string('plant_part', 20);
            $table->smallInteger('began_days')->nullable();
            $table->string('words', 300)->nullable();
            $table->string('state', 20)->default('no_ai');
            $table->string('ai_error', 40)->nullable();
            $table->timestamp('asked_at')->nullable();
            $table->foreignUuid('ai_call_id')->nullable()->constrained('ai_calls')->nullOnDelete();
            $table->jsonb('guesses')->default('[]');
            $table->string('outcome', 20)->nullable();
            $table->string('matched_key', 120)->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->string('notice_version', 20)->nullable();
            $table->timestamp('notice_at')->nullable();
            $table->uuid('form_key');
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('crop_photo_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('crop_photo_id')->constrained('crop_photos')->cascadeOnDelete();
            $table->smallInteger('page')->default(1);
            $table->string('path', 200);
            $table->integer('size_bytes')->default(0);
            $table->integer('width')->default(0);
            $table->integer('height')->default(0);
            $table->timestamp('created_at')->nullable();

            $table->unique(['crop_photo_id', 'page']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE crop_photos ADD CONSTRAINT crop_photos_state_check CHECK (state IN ('waiting', 'guessed', 'none', 'bad_picture', 'no_ai'))");
            DB::statement("ALTER TABLE crop_photos ADD CONSTRAINT crop_photos_outcome_check CHECK (outcome IS NULL OR (outcome = 'no_match' AND matched_key IS NULL) OR (outcome = 'matched' AND matched_key IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crop_photo_files');
        Schema::dropIfExists('crop_photos');
    }
};
