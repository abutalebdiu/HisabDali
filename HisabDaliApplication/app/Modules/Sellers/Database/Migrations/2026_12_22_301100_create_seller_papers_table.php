<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M15.01 The photo and the NID and tax papers of a seller application.
 * Added by hand.
 *
 * These are personal papers, so they are not documents of M34 (which staff
 * may see): the file is encrypted on the private disk and only the owner's
 * application page and the HisabDali admin's review page open it. One
 * active file per kind; a new upload replaces the old one, whose file is
 * deleted by the nightly job after sellers.paper_keep_days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seller_papers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('seller_profile_id')->constrained('seller_profiles')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('file_path', 255);
            $table->string('mime', 100);
            $table->bigInteger('size_bytes')->default(0);
            $table->char('sha256', 64)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('replaced_at')->nullable();
            $table->timestamp('purged_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['seller_profile_id', 'kind', 'status']);
            $table->index('sha256');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE seller_papers ADD CONSTRAINT seller_papers_status_check CHECK (status IN ('active', 'replaced'))");
            DB::statement("CREATE UNIQUE INDEX seller_papers_one_active ON seller_papers (seller_profile_id, kind) WHERE status = 'active'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seller_papers');
    }
};
