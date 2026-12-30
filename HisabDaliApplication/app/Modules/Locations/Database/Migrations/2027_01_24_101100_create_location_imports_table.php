<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M03.05 (batch 50): one row per CSV file of places an admin, the console or
 * the seeder brought in, with its comparison. The places themselves stay in
 * upazilas, unions and villages. Added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('location_imports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // upazila (with city corporations), thana, union, pourashava, ward, village or mahalla.
            $table->string('level_type', 20);
            // The place the file is about; both empty = the whole country.
            $table->string('scope_level', 10)->nullable();
            $table->uuid('scope_location_id')->nullable();
            $table->string('source', 10);
            $table->string('source_note', 250);
            $table->string('file_name', 200);
            $table->string('file_sha256', 64);
            $table->string('file_path', 200)->nullable();
            $table->string('status', 12)->default('uploaded');
            $table->unsignedInteger('rows_total')->default(0);
            $table->unsignedInteger('rows_done')->default(0);
            // { new, renamed, moved, filled, unchanged, error, missing, same_name, businesses, people }
            $table->jsonb('counts')->nullable();
            // A few rows of each kind, for the page.
            $table->jsonb('samples')->nullable();
            // What applying would write, so that the same is written that the admin saw.
            $table->string('fingerprint', 64)->nullable();
            $table->string('diff_path', 200)->nullable();
            $table->string('errors_path', 200)->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignUuid('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('validated_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('files_deleted_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE location_imports ADD CONSTRAINT location_imports_status_check CHECK (status IN ('uploaded', 'validating', 'ready', 'invalid', 'applying', 'applied', 'failed', 'cancelled'))");
            DB::statement("ALTER TABLE location_imports ADD CONSTRAINT location_imports_source_check CHECK (source IN ('bbs', 'gazette', 'admin'))");
            // The same file for the same level and place once; a cancelled or faulty one may come again.
            DB::statement("CREATE UNIQUE INDEX location_imports_file_unique ON location_imports (file_sha256, level_type, coalesce(scope_location_id, '00000000-0000-0000-0000-000000000000'::uuid)) WHERE status NOT IN ('cancelled', 'invalid')");
            // BR-M03.05-03: one import at a time writes places.
            DB::statement("CREATE UNIQUE INDEX location_imports_one_applying ON location_imports ((true)) WHERE status = 'applying'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('location_imports');
    }
};
