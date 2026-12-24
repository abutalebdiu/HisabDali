<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M48.06 The accounts of one month as a mosque shows them to everybody
 * (batch 30, by hand). Every version is kept: a draft, the published one, and
 * those that were replaced, taken back or dropped. Of a donor only the id of
 * the person stands here, never a name: whether the name may be shown is asked
 * again each time the page opens. Written by
 * App\Modules\MosquePublic\Support\PublicAccounts only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mosque_public_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The first day of the month.
            $table->date('month');
            $table->smallInteger('version');
            $table->string('state', 12)->default('draft');
            // Frozen sums (Support\Figures) and donors (Support\DonorList).
            $table->jsonb('figures');
            $table->jsonb('donors')->nullable();
            $table->boolean('show_donors')->default(false);
            $table->boolean('show_sums')->default(false);
            $table->string('words', 600)->nullable();
            $table->foreignUuid('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            // When the books were read for these figures.
            $table->timestampTz('prepared_at');
            $table->date('decided_on')->nullable();
            // Posts, never names: keys of config hisabdali.community.posts or own words.
            $table->jsonb('posts')->nullable();
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->string('close_reason', 200)->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'month', 'version']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE mosque_public_accounts ADD CONSTRAINT mosque_public_accounts_state_check CHECK (state IN ('draft', 'published', 'replaced', 'withdrawn', 'dropped'))");
            DB::statement("ALTER TABLE mosque_public_accounts ADD CONSTRAINT mosque_public_accounts_approved_check CHECK (state NOT IN ('published', 'replaced', 'withdrawn') OR (decided_on IS NOT NULL AND posts IS NOT NULL AND published_at IS NOT NULL))");
            DB::statement("CREATE UNIQUE INDEX mosque_public_accounts_one_published ON mosque_public_accounts (business_id, month) WHERE state = 'published'");
            DB::statement("CREATE UNIQUE INDEX mosque_public_accounts_one_draft ON mosque_public_accounts (business_id, month) WHERE state = 'draft'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mosque_public_accounts');
    }
};
