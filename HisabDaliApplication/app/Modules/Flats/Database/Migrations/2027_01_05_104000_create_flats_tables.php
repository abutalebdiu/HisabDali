<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M50.01 The flats of a building (batch 31): each is an asset of M33 (type
 * flat) with a row beside it here, and who owns it or rents it, with first
 * and last day. The people are parties of M10 with the role member; no number
 * of an identity card. Added by hand; written by App\Modules\Flats only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flats', function (Blueprint $table) {
            $table->foreignUuid('asset_id')->primary()->constrained('assets')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // "ভবন ২" or "B"; empty in a house with one building.
            $table->string('block', 40)->nullable();
            // 0 = the ground floor.
            $table->smallInteger('floor')->nullable();
            $table->string('number', 20);
            // Letters and digits only, small, for "is that the same flat".
            $table->string('block_key', 40)->default('');
            $table->string('number_key', 20);
            $table->integer('sq_ft')->nullable();
            $table->string('parking', 60)->nullable();
            // owner (the owner lives there), let, empty
            $table->string('state', 10)->default('owner');
            // Who pays the charge: owner, tenant
            $table->string('payer', 10)->default('owner');
            $table->string('note', 500)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'archived_at']);
        });

        Schema::create('flat_people', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('flats', 'asset_id')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            // owner, tenant
            $table->string('kind', 10);
            $table->date('from_on')->nullable();
            // The last day; empty = still there.
            $table->date('until_on')->nullable();
            $table->string('end_words', 200)->nullable();
            // Agreed to SMS: a word of the person, the same on every flat of that person.
            $table->boolean('sms_ok')->default(false);
            $table->date('sms_ok_on')->nullable();
            $table->foreignUuid('sms_ok_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'party_id']);
            $table->index(['asset_id', 'kind']);
            $table->unique(['business_id', 'form_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE flats ADD CONSTRAINT flats_state_check CHECK (state IN ('owner', 'let', 'empty') AND payer IN ('owner', 'tenant') AND (sq_ft IS NULL OR sq_ft > 0))");
            DB::statement('CREATE UNIQUE INDEX flats_number_unique ON flats (business_id, block_key, number_key) WHERE archived_at IS NULL');
            DB::statement("ALTER TABLE flat_people ADD CONSTRAINT flat_people_check CHECK (kind IN ('owner', 'tenant') AND (until_on IS NULL OR from_on IS NULL OR until_on >= from_on))");
            DB::statement('CREATE UNIQUE INDEX flat_people_now_unique ON flat_people (asset_id, party_id, kind) WHERE until_on IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('flat_people');
        Schema::dropIfExists('flats');
    }
};
