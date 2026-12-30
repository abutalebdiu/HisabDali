<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M85.03 What a fish farm says once for its daily sheet (kilos in a bag, the
 * word in the evening), and which work or cost on an empty pond was for which
 * cycle. The work itself is a row of livestock_records, the money a voucher.
 * Written by App\Modules\FishDaily\Support\FarmChoices and BeforeFish only.
 * Added by hand (batch 47).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fish_choices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('bag_kg', 7, 3)->nullable();
            $table->boolean('notice')->nullable();
            $table->timestamps();
        });

        Schema::create('fish_before_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_batch_id')->constrained('livestock_batches')->cascadeOnDelete();
            $table->foreignUuid('livestock_unit_id')->constrained('livestock_units')->cascadeOnDelete();
            // One of the two: lime, fertiliser and other work, or a cost of the pond.
            $table->foreignUuid('livestock_record_id')->nullable()->unique()->constrained('livestock_records')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // A cost shared over several ponds is one voucher.
            $table->unique(['voucher_id', 'livestock_unit_id']);
            $table->index('livestock_batch_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE fish_choices ADD CONSTRAINT fish_choices_check CHECK (bag_kg IS NULL OR bag_kg > 0)');
            DB::statement('ALTER TABLE fish_before_links ADD CONSTRAINT fish_before_links_check CHECK (num_nonnulls(livestock_record_id, voucher_id) = 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fish_before_links');
        Schema::dropIfExists('fish_choices');
    }
};
