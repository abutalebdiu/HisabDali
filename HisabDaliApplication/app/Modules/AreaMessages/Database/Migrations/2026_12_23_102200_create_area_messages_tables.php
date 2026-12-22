<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M22.05 Messages of HisabDali to everybody in a place.
 *
 * area_messages: the message, its place (a level and a row of M03, or the
 * whole country), who, and its way from draft to done. area_message_people:
 * who gets it, once each (the key is message and person), made when sending
 * begins, deleted after some months; the sums stay in "figures".
 * area_message_stops: who does not want news and offers. Added by hand
 * (batch 18).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('area_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('kind', 10);
            $table->string('title_bn', 100);
            $table->string('title_en', 100)->nullable();
            $table->string('body_bn', 480);
            $table->string('body_en', 480)->nullable();
            // A path on our own site only.
            $table->string('link', 300)->nullable();
            $table->string('level', 10)->default('country');
            $table->uuid('location_id')->nullable();
            // The place as it was called when it was chosen.
            $table->string('place_bn', 200)->nullable();
            $table->string('place_en', 200)->nullable();
            $table->string('who', 10)->default('everyone');
            $table->jsonb('business_types')->nullable();
            $table->boolean('by_sms')->default(false);
            $table->string('sms_bn', 480)->nullable();
            $table->string('sms_en', 480)->nullable();
            // Only an important one: SMS in the quiet hours too.
            $table->boolean('at_night')->default(false);
            $table->timestamp('send_at')->nullable();
            $table->string('state', 10)->default('draft');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Who changed the words last, and who asked for the approval: neither may approve it.
            $table->foreignUuid('written_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('asked_at')->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            // Why it came back to the writer, was stopped or called off.
            $table->string('reason', 200)->nullable();
            $table->foreignUuid('stopped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            // What was expected when it was asked for, and the sums once the people are deleted.
            $table->jsonb('expected')->nullable();
            $table->jsonb('figures')->nullable();
            $table->timestamps();

            $table->index(['state', 'send_at']);
        });

        Schema::create('area_message_people', function (Blueprint $table) {
            $table->foreignUuid('area_message_id')->constrained('area_messages')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('state', 10)->default('waiting');
            $table->smallInteger('tries')->default(0);
            $table->timestamp('told_at')->nullable();
            // null = no SMS for this person.
            $table->string('sms_state', 10)->nullable();
            $table->smallInteger('sms_parts')->default(0);
            $table->timestamp('sms_at')->nullable();
            $table->string('error', 60)->nullable();
            $table->timestamp('taken_at')->nullable();

            $table->primary(['area_message_id', 'user_id']);
            $table->index(['area_message_id', 'state']);
            $table->index(['sms_state', 'sms_at']);
            $table->index('user_id');
        });

        Schema::create('area_message_stops', function (Blueprint $table) {
            $table->foreignUuid('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE area_messages ADD CONSTRAINT area_messages_kind_check CHECK (kind IN ('important', 'news'))");
            DB::statement("ALTER TABLE area_messages ADD CONSTRAINT area_messages_level_check CHECK (level IN ('country', 'division', 'district', 'upazila', 'union') AND (level = 'country') = (location_id IS NULL))");
            DB::statement("ALTER TABLE area_messages ADD CONSTRAINT area_messages_who_check CHECK (who IN ('everyone', 'owners', 'buyers'))");
            DB::statement("ALTER TABLE area_messages ADD CONSTRAINT area_messages_state_check CHECK (state IN ('draft', 'asked', 'approved', 'sending', 'stopped', 'done', 'cancelled'))");
            DB::statement("ALTER TABLE area_messages ADD CONSTRAINT area_messages_link_check CHECK (link IS NULL OR (link LIKE '/%' AND link NOT LIKE '//%'))");
            DB::statement('ALTER TABLE area_messages ADD CONSTRAINT area_messages_sms_check CHECK (NOT by_sms OR sms_bn IS NOT NULL)');
            // The one who approves is another person than the one who wrote or asked.
            DB::statement('ALTER TABLE area_messages ADD CONSTRAINT area_messages_two_check CHECK (approved_by IS NULL OR ((created_by IS NULL OR approved_by <> created_by) AND (written_by IS NULL OR approved_by <> written_by) AND (asked_by IS NULL OR approved_by <> asked_by)))');
            DB::statement("ALTER TABLE area_message_people ADD CONSTRAINT area_message_people_state_check CHECK (state IN ('waiting', 'taken', 'sent', 'skipped', 'failed'))");
            DB::statement("ALTER TABLE area_message_people ADD CONSTRAINT area_message_people_sms_check CHECK (sms_state IS NULL OR sms_state IN ('waiting', 'taken', 'sent', 'skipped', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('area_message_stops');
        Schema::dropIfExists('area_message_people');
        Schema::dropIfExists('area_messages');
    }
};
