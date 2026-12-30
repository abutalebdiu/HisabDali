<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M24.10 Businesses an admin chose to try a module in pilot, beside the pilot
 * districts, and why a module went off at a business when it was not the owner
 * who did it ('rollout_removed'). Added by hand (batch 49).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_pilot_businesses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('module_id')->constrained('modules')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 250)->nullable();
            $table->timestamps();
            $table->unique(['module_id', 'business_id']);
            $table->index('business_id');
        });

        Schema::table('business_modules', function (Blueprint $table) {
            $table->string('off_reason', 40)->nullable();
            $table->timestamp('off_at')->nullable();
        });

        Schema::table('module_rollout_changes', function (Blueprint $table) {
            // How many businesses had it on and lost it with this change.
            $table->unsignedInteger('switched_off')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('module_rollout_changes', fn (Blueprint $table) => $table->dropColumn('switched_off'));
        Schema::table('business_modules', fn (Blueprint $table) => $table->dropColumn(['off_reason', 'off_at']));
        Schema::dropIfExists('module_pilot_businesses');
    }
};
