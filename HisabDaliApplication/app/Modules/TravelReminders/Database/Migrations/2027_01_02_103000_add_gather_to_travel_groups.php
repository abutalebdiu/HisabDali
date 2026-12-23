<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** M44.06 When and where the people of a group come together, as the agency typed it; empty until it is known. Added by hand (batch 28). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('travel_groups', function (Blueprint $table) {
            $table->timestampTz('gather_at')->nullable();
            $table->string('gather_place', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('travel_groups', fn (Blueprint $table) => $table->dropColumn(['gather_at', 'gather_place']));
    }
};
