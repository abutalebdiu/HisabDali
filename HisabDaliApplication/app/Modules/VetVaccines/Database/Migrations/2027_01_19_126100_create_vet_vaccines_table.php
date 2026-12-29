<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M78.03 Vaccines given to the animals of a vet clinic, and the next days. A
 * next day is a row that waits (planned) until it is given or called off; its
 * date stands as a schedule of M41.03 too. A flock is one row with its count.
 * What was sold is read from the sale or the bill of the visit, never kept
 * here. Written only by Support\Vaccines and Support\Sells. Added by hand
 * (batch 45).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vet_vaccines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('animal_id')->constrained('vet_animals')->cascadeOnDelete();
            $table->foreignUuid('visit_id')->nullable()->constrained('vet_visits')->nullOnDelete();
            $table->string('name', 80);
            // Out of the goods of the clinic (kind vaccine); null = only words.
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignUuid('lot_id')->nullable()->constrained('lots')->nullOnDelete();
            $table->string('lot_word', 40)->nullable();
            $table->unsignedInteger('count')->default(1);
            $table->string('state', 7)->default('planned');
            $table->date('due_on')->nullable();
            $table->date('given_on')->nullable();
            $table->string('by_name', 80)->nullable();
            $table->string('note', 200)->nullable();
            // The one this next day came from.
            $table->uuid('after_id')->nullable()->unique();
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            // A common sale written from here; whether it stands says the sale.
            $table->foreignUuid('voucher_id')->nullable()->index()->constrained('vouchers')->nullOnDelete();
            $table->uuid('form_key')->nullable();
            $table->unsignedSmallInteger('line_no')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key', 'line_no']);
            $table->index(['business_id', 'state', 'due_on']);
            // The morning notice looks over all clinics at once.
            $table->index(['state', 'due_on']);
            $table->index(['business_id', 'given_on']);
            $table->index('animal_id');
            $table->index('visit_id');
        });

        Schema::table('vet_vaccines', fn (Blueprint $table) => $table->foreign('after_id')->references('id')->on('vet_vaccines')->nullOnDelete());
        DB::statement("ALTER TABLE vet_vaccines ADD CONSTRAINT vet_vaccines_state_check CHECK (state IN ('planned', 'given', 'dropped') AND count >= 1 AND (state = 'given' OR due_on IS NOT NULL) AND ((state = 'given') = (given_on IS NOT NULL)))");
    }

    public function down(): void
    {
        Schema::dropIfExists('vet_vaccines');
    }
};
