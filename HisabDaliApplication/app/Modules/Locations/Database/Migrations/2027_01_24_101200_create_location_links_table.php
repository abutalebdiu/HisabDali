<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M03.02 (batch 50): which wards of a city corporation a metropolitan thana
 * covers, many to many. Added by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('location_links', function (Blueprint $table) {
            $table->foreignUuid('thana_id')->constrained('upazilas')->cascadeOnDelete();
            $table->foreignUuid('ward_id')->constrained('unions')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->primary(['thana_id', 'ward_id']);
            $table->index('ward_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_links');
    }
};
