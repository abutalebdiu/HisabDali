<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M37.02 Drivers: one row on top of a party (name and mobile are the
 * party's), who stands guarantee for them, and the pictures of their papers.
 * NID and licence numbers, birth date and address are encrypted; pictures
 * are encrypted files on the private disk. Written only by
 * App\Modules\Drivers\Support\Drivers. Added by hand (batch 21).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            $table->string('status', 10)->default('active');
            $table->date('joined_on');
            $table->date('left_on')->nullable();
            $table->string('left_reason', 200)->nullable();
            $table->string('father_name', 100)->nullable();
            $table->text('address_enc')->nullable();
            $table->text('birth_date_enc')->nullable();
            $table->text('nid_enc')->nullable();
            $table->char('nid_hash', 64)->nullable();
            $table->string('nid_last4', 4)->nullable();
            $table->text('licence_enc')->nullable();
            $table->char('licence_hash', 64)->nullable();
            $table->string('licence_last4', 4)->nullable();
            $table->string('licence_class', 15)->nullable();
            $table->boolean('licence_pro')->nullable();
            $table->date('licence_ends_on')->nullable();
            // The paper of M34 that reminds of the last day; it holds no picture and only the last 4 of the number.
            $table->foreignUuid('licence_document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->string('emergency_name', 100)->nullable();
            $table->string('emergency_relation', 40)->nullable();
            $table->text('emergency_mobile_enc')->nullable();
            $table->string('emergency_mobile_last4', 4)->nullable();
            // The driver agreed that the NID and pictures of papers are kept.
            $table->date('agreed_on')->nullable();
            $table->foreignUuid('agreed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            // NID, licence number and pictures were deleted after the driver left.
            $table->timestamp('purged_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'party_id']);
            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'nid_hash']);
            $table->index(['business_id', 'licence_hash']);
        });

        Schema::create('driver_guarantors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            $table->string('relation', 40)->nullable();
            $table->text('nid_enc')->nullable();
            $table->char('nid_hash', 64)->nullable();
            $table->string('nid_last4', 4)->nullable();
            $table->timestamps();

            $table->unique(['driver_id', 'party_id']);
            $table->index('business_id');
        });

        Schema::create('driver_papers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('driver_id')->constrained('drivers')->cascadeOnDelete();
            $table->foreignUuid('guarantor_id')->nullable()->constrained('driver_guarantors')->cascadeOnDelete();
            $table->string('kind', 20);
            // A file on the private disk, encrypted.
            $table->string('file_path', 200);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');

            $table->index(['business_id', 'driver_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE drivers ADD CONSTRAINT drivers_status_check CHECK (status IN ('active', 'left') AND (status = 'left') = (left_on IS NOT NULL) AND (left_on IS NULL OR left_on >= joined_on))");
            DB::statement("ALTER TABLE drivers ADD CONSTRAINT drivers_licence_class_check CHECK (licence_class IS NULL OR licence_class IN ('light', 'medium', 'heavy', 'motorcycle', 'three_wheeler'))");
            DB::statement("ALTER TABLE driver_papers ADD CONSTRAINT driver_papers_kind_check CHECK (kind IN ('photo', 'nid_front', 'nid_back', 'licence_front', 'licence_back', 'guarantor_paper') AND (kind = 'guarantor_paper') = (guarantor_id IS NOT NULL))");
            DB::statement('CREATE UNIQUE INDEX driver_papers_one ON driver_papers (driver_id, kind) WHERE guarantor_id IS NULL');
            DB::statement('CREATE UNIQUE INDEX driver_papers_guarantor_one ON driver_papers (guarantor_id, kind) WHERE guarantor_id IS NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('driver_papers');
        Schema::dropIfExists('driver_guarantors');
        Schema::dropIfExists('drivers');
        // Papers without a file were made only for the last day of a driver's licence.
        DB::table('documents')->where('file_path', '')->where('kind', 'driving_license')->delete();
    }
};
