<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M36.03 (batch 11) The photos an AI draft was read from. Added by hand (a
 * child table of ai_drafts without pages of its own, like seller_papers).
 *
 *  - ai_draft_photos: one row per page. The file is a small JPEG without
 *    EXIF, encrypted on the private disk; sha256 is that of the file as it
 *    came, to notice the same photo sent again. voucher_id is filled when
 *    the draft is saved as an entry: from then on the photo belongs to it.
 *    purged_at: the file was deleted, the row stays.
 *  - ai_drafts: input_mode "photo"; paper_kind (receipt, memo, challan,
 *    unsure); notice_version and notice_at: which text about sending the
 *    picture the person agreed to, and when.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_drafts', function (Blueprint $table) {
            $table->string('paper_kind', 10)->nullable();
            $table->string('notice_version', 20)->nullable();
            $table->timestamp('notice_at')->nullable();
        });

        Schema::create('ai_draft_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('ai_draft_id')->constrained('ai_drafts')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->smallInteger('page')->default(1);
            $table->string('file_path', 200);
            $table->string('mime', 40);
            $table->integer('size_bytes')->default(0);
            $table->integer('width')->default(0);
            $table->integer('height')->default(0);
            $table->char('sha256', 64);
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();

            $table->unique(['ai_draft_id', 'page']);
            $table->index(['business_id', 'sha256']);
            $table->index('voucher_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ai_drafts DROP CONSTRAINT IF EXISTS ai_drafts_input_mode_check');
            DB::statement("ALTER TABLE ai_drafts ADD CONSTRAINT ai_drafts_input_mode_check CHECK (input_mode IN ('text', 'voice', 'photo'))");
            DB::statement("ALTER TABLE ai_drafts ADD CONSTRAINT ai_drafts_paper_kind_check CHECK (paper_kind IS NULL OR paper_kind IN ('receipt', 'memo', 'challan', 'unsure'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_draft_photos');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ai_drafts DROP CONSTRAINT IF EXISTS ai_drafts_paper_kind_check');
            // Drafts made from a photo stay readable as typed ones.
            DB::statement("UPDATE ai_drafts SET input_mode = 'text' WHERE input_mode = 'photo'");
            DB::statement('ALTER TABLE ai_drafts DROP CONSTRAINT IF EXISTS ai_drafts_input_mode_check');
            DB::statement("ALTER TABLE ai_drafts ADD CONSTRAINT ai_drafts_input_mode_check CHECK (input_mode IN ('text', 'voice'))");
        }

        Schema::table('ai_drafts', function (Blueprint $table) {
            $table->dropColumn(['paper_kind', 'notice_version', 'notice_at']);
        });
    }
};
