<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.17 What the AI proposed for an ad (kind "writer") or for an answer in
 * a talk about it (kind "reply"), written only by
 * App\Modules\AdWriter\Support\{AdDrafts, AdReplies}:
 *
 *  - business_id: whose free drafts or credit paid; empty = HisabDali;
 *  - state: waiting (the AI is asked), proposed (on the form, not kept yet),
 *    kept (the person saved or sent it), dropped, failed;
 *  - proposed: field => value as the server let it through; filled: the
 *    fields that were empty and got it; open: those of them the person has
 *    not looked at yet; kept: field => whether the person left it as it was;
 *  - goes after 90 days, or with the ad (so with the account).
 *
 * ads.ai_words: words of the title or description are still the AI's;
 * ads.auto_there: "is it still there?" is answered by itself (off at the
 * start); ad_chat_messages.auto: such an answer. Added by hand (batch 48).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_ai_drafts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->foreignUuid('ad_chat_id')->nullable()->constrained('ad_chats')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->string('kind', 10);
            $table->string('state', 10)->default('waiting');
            $table->uuid('form_key');
            $table->string('words', 500)->nullable();
            $table->string('error', 40)->nullable();
            $table->jsonb('proposed')->default('{}');
            $table->jsonb('filled')->default('[]');
            $table->jsonb('open')->default('[]');
            $table->jsonb('kept')->default('{}');
            // What the AI itself was not sure of.
            $table->jsonb('unsure')->default('[]');
            $table->foreignUuid('ai_call_id')->nullable()->constrained('ai_calls')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'form_key']);
            $table->index(['ad_id', 'kind', 'created_at']);
            $table->index('created_at');
        });

        DB::statement("ALTER TABLE ad_ai_drafts ADD CONSTRAINT ad_ai_drafts_kind_check CHECK (kind IN ('writer', 'reply') AND (kind = 'reply') = (ad_chat_id IS NOT NULL))");
        DB::statement("ALTER TABLE ad_ai_drafts ADD CONSTRAINT ad_ai_drafts_state_check CHECK (state IN ('waiting', 'proposed', 'kept', 'dropped', 'failed'))");
        DB::statement("ALTER TABLE ad_ai_drafts ADD CONSTRAINT ad_ai_drafts_json_check CHECK (jsonb_typeof(proposed) = 'object' AND jsonb_typeof(kept) = 'object' AND jsonb_typeof(filled) = 'array' AND jsonb_typeof(open) = 'array' AND jsonb_typeof(unsure) = 'array')");

        Schema::table('ads', function (Blueprint $table) {
            $table->boolean('ai_words')->default(false);
            $table->boolean('auto_there')->default(false);
        });
        Schema::table('ad_chat_messages', fn (Blueprint $table) => $table->boolean('auto')->default(false));
        DB::statement("CREATE UNIQUE INDEX ad_chat_messages_auto_once ON ad_chat_messages (ad_chat_id) WHERE auto");
    }

    public function down(): void
    {
        Schema::table('ad_chat_messages', fn (Blueprint $table) => $table->dropColumn('auto'));
        Schema::table('ads', fn (Blueprint $table) => $table->dropColumn(['ai_words', 'auto_there']));
        Schema::dropIfExists('ad_ai_drafts');
    }
};
