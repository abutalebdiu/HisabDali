<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M55.01 The houses of a landlord and what is let in them (batch 33): each
 * is an asset of M33 (types rent_house and rent_unit) with a row beside it
 * here. Address, words, numbers of meters and the rent asked for are
 * encrypted together in data_enc. Made with "php artisan hisab:crud
 * rent_houses" and "rent_units", then edited by hand; written by
 * App\Modules\Properties only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rent_houses', function (Blueprint $table) {
            $table->foreignUuid('asset_id')->primary()->constrained('assets')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // Letters and digits only, small, for "is that the same house".
            $table->string('name_key', 80);
            // house, building, market, tinshed, store, other
            $table->string('kind', 12)->default('house');
            $table->string('district', 40)->nullable();
            $table->string('upazila', 80)->nullable();
            $table->smallInteger('floors')->nullable();
            // Encrypted: address, words.
            $table->text('data_enc')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'archived_at']);
        });

        Schema::create('rent_units', function (Blueprint $table) {
            $table->foreignUuid('asset_id')->primary()->constrained('assets')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('house_id')->constrained('rent_houses', 'asset_id')->cascadeOnDelete();
            $table->string('number', 20);
            $table->string('number_key', 20);
            // flat, room, seat, shop, office, store, garage, other
            $table->string('kind', 10)->default('flat');
            // 0 = the ground floor.
            $table->smallInteger('floor')->nullable();
            $table->integer('sq_ft')->nullable();
            $table->smallInteger('rooms')->nullable();
            // free (to let), own (the owner uses it), repair. That it is let is read from the tenants, never written here.
            $table->string('use', 10)->default('free');
            // Empty, used or under repair since this day, when the owner knows it.
            $table->date('use_on')->nullable();
            // More than one tenant at a time (a room that is shared).
            $table->boolean('shared')->default(false);
            // Encrypted: rent asked for (paisa), numbers of meters, words.
            $table->text('data_enc')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'archived_at']);
            $table->index('house_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE UNIQUE INDEX rent_houses_name_unique ON rent_houses (business_id, name_key) WHERE archived_at IS NULL');
            DB::statement('CREATE UNIQUE INDEX rent_units_number_unique ON rent_units (house_id, number_key) WHERE archived_at IS NULL');
            DB::statement("ALTER TABLE rent_units ADD CONSTRAINT rent_units_check CHECK (use IN ('free', 'own', 'repair') AND (sq_ft IS NULL OR sq_ft > 0))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rent_units');
        Schema::dropIfExists('rent_houses');
    }
};
