<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M78.02, M78.04 Visits of animals to a vet clinic or of the vet to a farm,
 * what was found and advised, and the bill (batch 45). The bill is an
 * ordinary sale; here stands only which visit it belongs to and what each
 * line of it was for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vet_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('serial');
            $table->date('day');
            $table->string('place', 6)->default('clinic');
            $table->string('state', 9)->default('here');
            $table->foreignUuid('party_id')->constrained('parties');
            $table->string('vet_name', 80)->nullable();
            $table->string('vet_reg', 40)->nullable();
            $table->text('says')->nullable();
            $table->text('found')->nullable();
            $table->text('treatment')->nullable();
            // Days after the visit in which milk, meat, eggs are not sold: the vet's own word.
            $table->unsignedSmallInteger('milk_days')->nullable();
            $table->unsignedSmallInteger('meat_days')->nullable();
            $table->unsignedSmallInteger('egg_days')->nullable();
            $table->date('come_on')->nullable();
            // There and back, for the charge of the way.
            $table->decimal('km', 7, 1)->nullable();
            $table->timestampTz('arrived_at')->nullable();
            $table->timestampTz('done_at')->nullable();
            // Closed without a bill: nothing is taken.
            $table->boolean('free')->default(false);
            $table->string('cancel_why', 200)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'serial']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day', 'state']);
            $table->index('party_id');
        });

        Schema::create('vet_visit_animals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('visit_id')->constrained('vet_visits')->cascadeOnDelete();
            $table->foreignUuid('animal_id')->constrained('vet_animals');
            $table->decimal('weight_kg', 8, 2)->nullable();
            // In degrees Fahrenheit, as the thermometers of vets here show it.
            $table->decimal('temperature', 5, 1)->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->unique(['visit_id', 'animal_id']);
            $table->index('animal_id');
        });

        // Advice, in the vet's own words: nothing leaves the stock by it.
        Schema::create('vet_visit_medicines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('visit_id')->constrained('vet_visits')->cascadeOnDelete();
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->string('name', 120);
            $table->string('how_much', 80)->nullable();
            $table->string('how_often', 80)->nullable();
            $table->unsignedSmallInteger('days')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index('visit_id');
        });

        Schema::create('vet_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('visit_id')->constrained('vet_visits')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->boolean('stands')->default(true);
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('undone_at')->nullable();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'stands']);
        });

        Schema::create('vet_bill_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('vet_bills')->cascadeOnDelete();
            $table->foreignUuid('voucher_line_id')->unique()->constrained('voucher_lines')->cascadeOnDelete();
            // clinic, again, farm, further, way, work, goods
            $table->string('kind', 7);
            // The vaccine this line sells (M78.03, vet_vaccines); no foreign key: that table is made later.
            $table->uuid('vaccine_id')->nullable()->index();
            $table->timestamps();
            $table->index(['bill_id', 'kind']);
        });

        DB::statement("ALTER TABLE vet_visits ADD CONSTRAINT vet_visits_state_check CHECK (state IN ('booked', 'here', 'done', 'cancelled') AND place IN ('clinic', 'farm') AND (NOT free OR state = 'done'))");
        DB::statement("ALTER TABLE vet_bill_lines ADD CONSTRAINT vet_bill_lines_kind_check CHECK (kind IN ('clinic', 'again', 'farm', 'further', 'way', 'work', 'goods'))");
        // One bill of a visit at a time.
        DB::statement('CREATE UNIQUE INDEX vet_bills_one ON vet_bills (visit_id) WHERE stands');
    }

    public function down(): void
    {
        Schema::dropIfExists('vet_bill_lines');
        Schema::dropIfExists('vet_bills');
        Schema::dropIfExists('vet_visit_medicines');
        Schema::dropIfExists('vet_visit_animals');
        Schema::dropIfExists('vet_visits');
    }
};
