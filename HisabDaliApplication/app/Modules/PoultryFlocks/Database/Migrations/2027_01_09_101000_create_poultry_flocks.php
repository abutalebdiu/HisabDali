<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M57.01 What only a poultry farm knows of a batch (batch 35): what the
 * birds are kept for, how many were paid for, when he means to sell. How many
 * are alive is the sum of livestock_records, and the price of a chick is in
 * the books only. Made with "php artisan hisab:crud poultry_flocks", then
 * edited by hand; written by App\Modules\PoultryFlocks\Support\Flocks only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('poultry_flocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_batch_id')->unique()->constrained('livestock_batches')->cascadeOnDelete();
            // broiler, layer, sonali, duck, breeder or other (config poultry.uses).
            $table->string('use', 10);
            // Chicks he paid for, those that came free, and those dead when the box was opened. Empty when it is not known.
            $table->integer('bought')->nullable();
            $table->integer('free')->nullable();
            $table->integer('dead_arrival')->nullable();
            // The flock was there before he began with HisabDali; what it had cost by then, as he says it. It is not in the books.
            $table->boolean('was_there')->default(false);
            $table->bigInteger('before_paisa')->nullable();
            // After how many days of life he means to sell.
            $table->smallInteger('target_days')->nullable();
            // Where in the shed, and what lies on the floor: free words.
            $table->string('room', 80)->nullable();
            $table->string('litter', 80)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'use']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE poultry_flocks ADD CONSTRAINT poultry_flocks_check CHECK (coalesce(bought, 0) >= 0 AND coalesce(free, 0) >= 0 AND coalesce(dead_arrival, 0) >= 0 AND coalesce(before_paisa, 0) >= 0 AND coalesce(target_days, 1) > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('poultry_flocks');
    }
};
