<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.05, M80.06 Getting in touch about a personal ad. ad_looks says who
 * asked for a number and when; ad_calls who wants to be called back;
 * ad_saves who keeps which ad. ad_chats is one talk of the poster and one
 * person about one ad, ad_chat_messages what they wrote (also the steps of a
 * price offer), ad_chat_photos private files, ad_offers the prices named.
 * ad_chat_blocks says who may not reach whom, ad_chat_reports what one side
 * told HisabDali: without a report no admin reads a talk.
 * Added by hand (batch 20).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_looks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 10);
            $table->timestamp('created_at');

            $table->index(['user_id', 'created_at']);
            $table->index(['ad_id', 'created_at']);
            $table->index('created_at');
        });

        Schema::create('ad_calls', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->foreignUuid('poster_id')->constrained('users')->cascadeOnDelete();
            // Who wants to be called; the number is read from the account, no copy is kept here.
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('time_of_day', 10);
            $table->timestamp('done_at')->nullable();
            $table->string('done_by', 10)->nullable();
            $table->timestamps();

            $table->index(['poster_id', 'done_at', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('ad_saves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('ad_id')->constrained('ads')->cascadeOnDelete();
            // As it stood that day: what the poster writes later may not be public yet.
            $table->string('title', 200);
            $table->unsignedBigInteger('price_paisa')->nullable();
            $table->timestamp('created_at');

            $table->unique(['user_id', 'ad_id']);
            $table->index('ad_id');
        });

        Schema::create('ad_chats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Empty when the ad was deleted; the talk stays to be read.
            $table->foreignUuid('ad_id')->nullable()->constrained('ads')->nullOnDelete();
            $table->foreignUuid('poster_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('buyer_id')->constrained('users')->cascadeOnDelete();
            // The ad's title when the talk began.
            $table->string('subject', 200);
            $table->unsignedInteger('last_no')->default(0);
            $table->string('last_side', 10)->nullable();
            $table->timestamp('last_at');
            $table->unsignedInteger('buyer_unread')->default(0);
            $table->unsignedInteger('poster_unread')->default(0);
            // An account of the two was deleted: it goes as soon as no report keeps it.
            $table->timestamp('delete_after')->nullable();
            $table->timestamps();

            $table->unique(['ad_id', 'buyer_id']);
            $table->index(['poster_id', 'last_at']);
            $table->index(['buyer_id', 'last_at']);
            $table->index('last_at');
        });

        Schema::create('ad_chat_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_chat_id')->constrained('ad_chats')->cascadeOnDelete();
            $table->unsignedInteger('message_no');
            $table->string('side', 10);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            // text, or a step of a price offer with its price.
            $table->string('what', 12)->default('text');
            $table->text('body')->nullable();
            // A ready answer or question: each reads it in the own language.
            $table->string('ready', 20)->nullable();
            $table->unsignedBigInteger('paisa')->nullable();
            // What the reader is warned of: link, number, advance, code.
            $table->jsonb('warnings')->default('[]');
            $table->timestamp('created_at');

            $table->unique(['ad_chat_id', 'message_no']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('ad_chat_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_chat_id')->constrained('ad_chats')->cascadeOnDelete();
            $table->foreignUuid('ad_chat_message_id')->constrained('ad_chat_messages')->cascadeOnDelete();
            $table->string('path', 200);
            $table->timestamp('created_at');

            $table->index('ad_chat_message_id');
            $table->index('ad_chat_id');
        });

        Schema::create('ad_offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_chat_id')->constrained('ad_chats')->cascadeOnDelete();
            // Who named the price.
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('price_paisa');
            // The poster's own price, when the answer was "for so much".
            $table->unsignedBigInteger('other_paisa')->nullable();
            // open: the poster answers; other: the asker answers; yes, no, replaced by a new one, taken back.
            $table->string('state', 10)->default('open');
            $table->timestamp('answered_at')->nullable();
            $table->timestamps();

            $table->index(['ad_chat_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('ad_chat_blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // This person may not reach by_id; by_id empty = nobody at all (only HisabDali does that).
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('by_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->boolean('by_support')->default(false);
            $table->foreignUuid('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index('by_id');
        });

        Schema::create('ad_chat_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_chat_id')->constrained('ad_chats')->cascadeOnDelete();
            $table->string('side', 10);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 20);
            $table->string('note', 500)->nullable();
            $table->string('state', 10)->default('open');
            $table->string('result', 20)->nullable();
            $table->string('answer', 500)->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['state', 'created_at']);
            $table->index('ad_chat_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE ad_looks ADD CONSTRAINT ad_looks_kind_check CHECK (kind IN ('number', 'whatsapp'))");
            DB::statement('ALTER TABLE ad_calls ADD CONSTRAINT ad_calls_done_check CHECK ((done_at IS NULL) = (done_by IS NULL) AND poster_id <> user_id)');
            DB::statement('ALTER TABLE ad_chats ADD CONSTRAINT ad_chats_two_check CHECK (poster_id <> buyer_id)');
            DB::statement("ALTER TABLE ad_chat_messages ADD CONSTRAINT ad_chat_messages_side_check CHECK (side IN ('buyer', 'poster') AND jsonb_typeof(warnings) = 'array')");
            DB::statement("ALTER TABLE ad_chat_messages ADD CONSTRAINT ad_chat_messages_what_check CHECK (what IN ('text', 'offer', 'offer_yes', 'offer_no', 'offer_other', 'offer_agreed', 'offer_back') AND (what = 'text') = (paisa IS NULL))");
            DB::statement("ALTER TABLE ad_offers ADD CONSTRAINT ad_offers_state_check CHECK (state IN ('open', 'other', 'yes', 'no', 'replaced', 'back') AND price_paisa > 0 AND (other_paisa IS NULL OR other_paisa > 0) AND (state <> 'other' OR other_paisa IS NOT NULL))");
            DB::statement('ALTER TABLE ad_chat_blocks ADD CONSTRAINT ad_chat_blocks_by_check CHECK (by_support OR by_id IS NOT NULL)');
            DB::statement("ALTER TABLE ad_chat_reports ADD CONSTRAINT ad_chat_reports_state_check CHECK (side IN ('buyer', 'poster') AND state IN ('open', 'closed') AND (state = 'open') = (closed_at IS NULL))");
            // One wish for a call and one offer that waits at a time; the same block or report not twice.
            DB::statement('CREATE UNIQUE INDEX ad_calls_open_unique ON ad_calls (ad_id, user_id) WHERE done_at IS NULL');
            DB::statement("CREATE UNIQUE INDEX ad_offers_waiting_unique ON ad_offers (ad_chat_id) WHERE state IN ('open', 'other')");
            DB::statement('CREATE UNIQUE INDEX ad_chat_blocks_unique ON ad_chat_blocks (user_id, by_id, by_support) NULLS NOT DISTINCT');
            DB::statement("CREATE UNIQUE INDEX ad_chat_reports_open_unique ON ad_chat_reports (ad_chat_id, side) WHERE state = 'open'");
        }
    }

    public function down(): void
    {
        foreach (['ad_chat_reports', 'ad_chat_blocks', 'ad_offers', 'ad_chat_photos', 'ad_chat_messages', 'ad_chats', 'ad_saves', 'ad_calls', 'ad_looks'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
