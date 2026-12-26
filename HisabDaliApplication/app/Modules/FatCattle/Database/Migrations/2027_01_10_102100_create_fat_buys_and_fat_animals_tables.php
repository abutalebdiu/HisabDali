<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M59.01 One going to the haat (fat_buys: day, place, seller, how the costs of
 * the day were shared) and what a fattening farm knows of an animal beside
 * livestock_units (fat_animals). No sums here: the money is in the trades and
 * vouchers of each animal. Written only by FatCattle\Support\{FatBuys,
 * FatCattle}. Added by hand (batch 36).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fat_buys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The same form sent twice is one purchase.
            $table->uuid('form_key');
            $table->date('done_on');
            // haat, home (at the seller's house), other.
            $table->string('place', 6);
            $table->string('place_name', 100)->nullable();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            // Costs of the day shared by price or alike.
            $table->string('shared', 5)->default('price');
            $table->string('note', 300)->nullable();
            // The whole purchase was taken back with its animals.
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'done_on']);
        });

        Schema::create('fat_animals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_unit_id')->unique()->constrained('livestock_units')->cascadeOnDelete();
            $table->foreignUuid('fat_lot_id')->nullable()->constrained('fat_lots');
            $table->foreignUuid('fat_buy_id')->nullable()->constrained('fat_buys')->nullOnDelete();
            // An ox (made so) is a male of livestock_units with this mark.
            $table->boolean('is_ox')->default(false);
            $table->string('place', 6)->nullable();
            $table->string('place_name', 100)->nullable();
            // Teeth or age, in the words of the haat.
            $table->string('teeth', 80)->nullable();
            // The first weight and how it was found: scale, tape (girth and length in inches) or eye.
            $table->decimal('bought_kg', 8, 2)->nullable();
            $table->string('bought_how', 5)->nullable();
            $table->decimal('girth_in', 6, 2)->nullable();
            $table->decimal('length_in', 6, 2)->nullable();
            // An animal that was there before: what it had cost, only in words.
            $table->string('price_words', 80)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'fat_lot_id']);
            $table->index('fat_buy_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE fat_buys ADD CONSTRAINT fat_buys_check CHECK (place IN ('haat', 'home', 'other') AND shared IN ('price', 'alike'))");
            DB::statement("ALTER TABLE fat_animals ADD CONSTRAINT fat_animals_check CHECK ((bought_kg IS NULL OR (bought_kg > 0 AND bought_how IN ('scale', 'tape', 'eye'))) AND (place IS NULL OR place IN ('haat', 'home', 'other')))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fat_animals');
        Schema::dropIfExists('fat_buys');
    }
};
