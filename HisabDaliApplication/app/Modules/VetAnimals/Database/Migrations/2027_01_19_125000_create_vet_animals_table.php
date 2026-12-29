<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M78.01 Animals that come to a vet clinic (batch 45). The owner is a party;
 * no mobile is kept here. A flock is one row with its count. This is no
 * animal of M30 (livestock_units): it belongs to somebody else, so it is no
 * asset and no stock of the clinic.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vet_animals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            $table->string('species', 10);
            $table->string('species_word', 40)->nullable();
            $table->string('name', 60)->nullable();
            $table->string('tag', 40)->nullable();
            $table->unsignedInteger('count')->default(1);
            $table->string('breed', 60)->nullable();
            $table->string('sex', 6)->nullable();
            $table->date('born_on')->nullable();
            // True: the day is reckoned back from "about so old".
            $table->boolean('born_about')->default(false);
            $table->string('colour', 80)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('state', 5)->default('here');
            $table->date('state_on')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'species']);
            $table->index('party_id');
        });

        DB::statement("ALTER TABLE vet_animals ADD CONSTRAINT vet_animals_facts_check CHECK (state IN ('here', 'dead', 'sold', 'gone') AND count >= 1 AND (sex IS NULL OR sex IN ('female', 'male', 'both')))");
    }

    public function down(): void
    {
        Schema::dropIfExists('vet_animals');
    }
};
