<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M48.07 What a mosque writes beside an asset of M33: how it came, the
 * papers of land and buildings, who uses it, and for things how many and
 * where. The numbers of deeds stand here and not with the asset, since the
 * asset's own fields go into the change log and may be shown on a QR page.
 * Added by hand (batch 30).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mosque_assets', function (Blueprint $table) {
            $table->foreignUuid('asset_id')->primary()->constrained('assets')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('came', 12)->nullable();
            $table->string('came_by', 120)->nullable();
            $table->date('came_on')->nullable();
            // Land and buildings.
            $table->string('mouza', 80)->nullable();
            $table->string('dag', 120)->nullable();
            $table->string('khatian', 120)->nullable();
            $table->string('deed_no', 60)->nullable();
            $table->date('deed_on')->nullable();
            // Number at the Waqf administration.
            $table->string('waqf_no', 60)->nullable();
            $table->string('mutawalli', 120)->nullable();
            $table->string('used_for', 12)->nullable();
            $table->string('used_by', 120)->nullable();
            $table->bigInteger('rent_paisa')->nullable();
            $table->string('rent_per', 6)->nullable();
            $table->date('rent_from')->nullable();
            $table->string('rent_words', 200)->nullable();
            $table->string('dispute', 500)->nullable();
            // Things.
            $table->unsignedInteger('pieces')->nullable();
            $table->string('kept_at', 120)->nullable();
            $table->string('condition', 12)->nullable();
            $table->date('looked_on')->nullable();
            $table->foreignUuid('looked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE mosque_assets ADD CONSTRAINT mosque_assets_lists_check CHECK ((came IS NULL OR came IN ('waqf', 'bought', 'gift', 'other')) AND (used_for IS NULL OR used_for IN ('mosque', 'graveyard', 'madrasa', 'rent', 'farming', 'empty', 'other')) AND (condition IS NULL OR condition IN ('good', 'repair', 'broken', 'not_found')))");
            DB::statement("ALTER TABLE mosque_assets ADD CONSTRAINT mosque_assets_rent_check CHECK ((rent_paisa IS NULL AND rent_per IS NULL) OR (rent_paisa > 0 AND rent_per IN ('month', 'year')))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mosque_assets');
    }
};
