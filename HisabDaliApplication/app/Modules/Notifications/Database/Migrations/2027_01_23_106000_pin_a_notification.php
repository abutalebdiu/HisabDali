<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M22.02 / M26.08 (FR-M26.08-09): a pinned in-app notice stays on top of the
 * list and as a banner on the first page until the person has opened it.
 * Added by hand (batch 49).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', fn (Blueprint $table) => $table->boolean('pinned')->default(false));
    }

    public function down(): void
    {
        Schema::table('notifications', fn (Blueprint $table) => $table->dropColumn('pinned'));
    }
};
