<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M55.04 (batch 34) A landlord's own bill (electricity of the stairs, WASA) names the house, so that its cost stands on that house. Empty for everybody else. Added by hand. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recurring_bills', function (Blueprint $table) {
            $table->foreignUuid('asset_id')->nullable()->constrained('assets')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('recurring_bills', function (Blueprint $table) {
            $table->dropConstrainedForeignId('asset_id');
        });
    }
};
