<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M57.04 What happened to eggs in the store that no record and no sale knows:
 * broken there, or counted anew. Eggs picked up are livestock_records, eggs
 * sold, eaten and given are livestock_trades; how many there are is always
 * worked out. Written only by App\Modules\PoultryEggs\Support\EggStore.
 * Added by hand (batch 35).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('poultry_egg_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The same form sent twice is one row.
            $table->uuid('form_key');
            // broken, count.
            $table->string('kind', 6);
            $table->date('done_on');
            // Fewer is below 0; of a count the difference it made.
            $table->integer('pieces');
            // Of a count: how many were found.
            $table->unsignedInteger('found')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'done_on']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE poultry_egg_moves ADD CONSTRAINT poultry_egg_moves_check CHECK ((kind = 'broken' AND pieces < 0 AND found IS NULL) OR (kind = 'count' AND found IS NOT NULL))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('poultry_egg_moves');
    }
};
