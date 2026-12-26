<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M58.03 One round of a cow: heat, service, check, dry off, and a calving or
 * not. Written only by DairyBreeding\Support\Breeding. The service and the
 * birth are records of the animal too (M30.02). Added by hand (batch 35).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dairy_breedings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_unit_id')->constrained('livestock_units')->cascadeOnDelete();
            // The rounds of one cow, one after the other.
            $table->unsignedInteger('turn');
            $table->date('heat_on')->nullable();
            $table->date('served_on')->nullable();
            $table->string('way', 4)->nullable();
            // The straw or the bull, and who came, in words.
            $table->string('semen', 100)->nullable();
            $table->string('by_whom', 100)->nullable();
            // The record of the service (and its cost).
            $table->foreignUuid('livestock_record_id')->nullable()->unique()->constrained('livestock_records')->nullOnDelete();
            $table->date('checked_on')->nullable();
            $table->string('result', 10)->default('open');
            $table->date('result_on')->nullable();
            $table->date('expected_on')->nullable();
            $table->date('dry_on')->nullable();
            $table->date('dried_on')->nullable();
            $table->foreignUuid('calving_record_id')->nullable()->unique()->constrained('livestock_records')->nullOnDelete();
            // Calves born alive that day (livestock_units), in the order they were written.
            $table->jsonb('calves')->default('[]');
            $table->string('note', 300)->nullable();
            // What each step changed, so that the last one can be taken back; with the key of its form.
            $table->jsonb('steps')->default('[]');
            // Schedules of its days: step => id.
            $table->jsonb('schedules')->default('{}');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['livestock_unit_id', 'turn']);
            $table->index(['business_id', 'result']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE dairy_breedings ADD CONSTRAINT dairy_breedings_result_check CHECK (result IN ('open', 'pregnant', 'empty', 'lost', 'calved'))");
            DB::statement("ALTER TABLE dairy_breedings ADD CONSTRAINT dairy_breedings_way_check CHECK (way IS NULL OR way IN ('ai', 'bull'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dairy_breedings');
    }
};
