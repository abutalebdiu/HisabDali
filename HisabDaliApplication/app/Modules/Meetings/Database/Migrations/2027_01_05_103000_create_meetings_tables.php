<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M49.06 Meetings, who came, words on each point, decisions, and who got the
 * call by SMS (batch 31). Began with "php artisan hisab:crud meetings", then
 * by hand. A meeting has a number for its kind in a business; its state is
 * planned, held, approved or cancelled. Who voted how is not kept anywhere.
 * Written by App\Modules\Meetings\Support only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->default('general');
            $table->string('kind_words', 60)->nullable();
            $table->integer('number');
            // Whom it calls: the members, the people of one committee, or nobody by name.
            $table->string('invites', 10)->default('members');
            $table->foreignUuid('committee_id')->nullable()->constrained('committees')->nullOnDelete();
            $table->date('day');
            $table->string('hour', 5)->nullable();
            $table->string('place', 150)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->string('state', 10)->default('planned');
            $table->string('cancel_words', 200)->nullable();
            // Held: how many were called and how many of them came (of the list, or typed when there is none), guests beside them.
            $table->integer('called_count')->nullable();
            $table->integer('came_count')->nullable();
            $table->integer('guests')->nullable();
            $table->string('guests_words', 200)->nullable();
            // What was needed on that day, worked out when it was written; null = no rule for it.
            $table->integer('quorum_least')->nullable();
            $table->foreignUuid('chair_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('chair_words', 100)->nullable();
            $table->foreignUuid('writer_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('writer_words', 100)->nullable();
            $table->date('approved_on')->nullable();
            $table->string('approved_words', 200)->nullable();
            $table->string('reopen_words', 200)->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'kind', 'number']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
        });

        Schema::create('meeting_points', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->smallInteger('sort');
            $table->string('title', 300);
            $table->string('words', 3000)->nullable();
            $table->timestamps();
            $table->unique(['meeting_id', 'sort']);
        });

        // Everybody who was called when it was held, and whether that person came.
        Schema::create('meeting_people', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('meeting_id')->constrained('meetings')->cascadeOnDelete();
            // Somebody deleted in M10 leaves a row without a name.
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('post', 60)->nullable();
            $table->integer('sort')->default(0);
            $table->boolean('came')->default(false);
            $table->timestamps();
            $table->unique(['meeting_id', 'party_id']);
            $table->index('party_id');
        });

        Schema::create('meeting_decisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->smallInteger('year');
            $table->integer('serial');
            $table->string('words', 2000);
            // Everybody agreed, or how many were for, against and not voting; only numbers, never who.
            $table->boolean('all_agreed')->default(true);
            $table->integer('votes_for')->nullable();
            $table->integer('votes_against')->nullable();
            $table->integer('votes_none')->nullable();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('who_words', 100)->nullable();
            $table->date('until_on')->nullable();
            $table->string('state', 10)->default('open');
            $table->date('state_on')->nullable();
            $table->string('state_words', 300)->nullable();
            // The last day that was told in the app; another one is told again.
            $table->date('told_until')->nullable();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'year', 'serial']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['meeting_id', 'serial']);
            $table->index(['business_id', 'state', 'until_on']);
        });

        // The call by SMS: once to a person for one day and hour. The row stands before the message goes.
        Schema::create('meeting_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('meeting_id')->constrained('meetings')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->string('for_when', 20);
            $table->string('state', 10);
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['meeting_id', 'party_id', 'for_when']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE meetings ADD CONSTRAINT meetings_kind_check CHECK (kind IN ('general', 'annual', 'special', 'committee', 'other') AND invites IN ('members', 'committee', 'nobody') AND number > 0)");
            DB::statement("ALTER TABLE meetings ADD CONSTRAINT meetings_state_check CHECK (state IN ('planned', 'held', 'approved', 'cancelled') AND (state = 'approved') = (approved_on IS NOT NULL))");
            DB::statement('ALTER TABLE meetings ADD CONSTRAINT meetings_counts_check CHECK (coalesce(came_count, 0) >= 0 AND coalesce(called_count, 0) >= 0 AND coalesce(guests, 0) >= 0)');
            DB::statement("ALTER TABLE meeting_decisions ADD CONSTRAINT meeting_decisions_state_check CHECK (state IN ('open', 'done', 'dropped') AND (state = 'open') = (state_on IS NULL))");
            DB::statement('ALTER TABLE meeting_decisions ADD CONSTRAINT meeting_decisions_votes_check CHECK ((all_agreed AND votes_for IS NULL AND votes_against IS NULL AND votes_none IS NULL) OR (NOT all_agreed AND votes_for >= 0 AND votes_against >= 0 AND votes_none >= 0))');
        }
    }

    public function down(): void
    {
        foreach (['meeting_messages', 'meeting_decisions', 'meeting_people', 'meeting_points', 'meetings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
