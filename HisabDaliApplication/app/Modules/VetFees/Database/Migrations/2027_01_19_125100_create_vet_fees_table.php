<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M78.02, M78.04 What a visit, the way to a farm and other work cost from which day (batch 45). Of a kind, an animal and a name the newest that has begun counts. No fee is proposed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vet_fees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 7);
            // Only for other work.
            $table->string('name', 80)->nullable();
            // Null: for all animals.
            $table->string('species', 10)->nullable();
            // 0 = nothing is taken. The way: for one kilometre.
            $table->bigInteger('amount_paisa');
            $table->date('starts_on');
            // Only for coming again.
            $table->unsignedSmallInteger('within_days')->nullable();
            // Other work that is not offered any more.
            $table->boolean('active')->default(true);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'kind', 'starts_on']);
        });

        DB::statement("ALTER TABLE vet_fees ADD CONSTRAINT vet_fees_kind_check CHECK (kind IN ('clinic', 'again', 'farm', 'further', 'way', 'work') AND amount_paisa >= 0 AND ((kind = 'work') = (name IS NOT NULL)))");
        DB::statement("CREATE UNIQUE INDEX vet_fees_once ON vet_fees (business_id, kind, coalesce(species, ''), lower(coalesce(name, '')), starts_on)");
    }

    public function down(): void
    {
        Schema::dropIfExists('vet_fees');
    }
};
