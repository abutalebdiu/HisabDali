<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M33.04 Who has an asset, from when to when: a person of the parties
 * (employee, driver, anybody) or a member of the business with a login. One
 * at a time. Written only by App\Modules\AssetCare\Support\Holders. Added by
 * hand (batch 21).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('asset_assignments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            $table->foreignUuid('party_id')->nullable()->constrained('parties');
            $table->foreignUuid('membership_id')->nullable()->constrained('memberships');
            $table->timestamp('from_at');
            $table->timestamp('to_at')->nullable();
            // good, worn, damaged: when given, when it came back.
            $table->string('state_given', 10)->nullable();
            $table->string('state_back', 10)->nullable();
            $table->string('run_kind', 5)->nullable();
            $table->decimal('value_given', 12, 1)->nullable();
            $table->decimal('value_back', 12, 1)->nullable();
            $table->string('note_given', 300)->nullable();
            $table->string('note_back', 300)->nullable();
            // back, handed_over, closed (the asset was sold or put away).
            $table->string('ended_by', 12)->nullable();
            $table->foreignUuid('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'to_at']);
            $table->index(['asset_id', 'from_at']);
            $table->index('party_id');
            $table->index('membership_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE asset_assignments ADD CONSTRAINT asset_assignments_person_check CHECK (num_nonnulls(party_id, membership_id) = 1 AND (to_at IS NULL OR to_at >= from_at))');
            DB::statement('CREATE UNIQUE INDEX asset_assignments_one_now ON asset_assignments (asset_id) WHERE to_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_assignments');
    }
};
