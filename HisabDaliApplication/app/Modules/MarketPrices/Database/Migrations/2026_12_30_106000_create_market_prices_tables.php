<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M29.01 What is priced, the markets, and the prices told of them. Added by hand (batch 25). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_subjects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The short name used in files and links, never changed.
            $table->string('key', 60)->unique();
            // crop, animal, fish, egg, milk, other.
            $table->string('sort_of', 12)->default('crop');
            $table->foreignUuid('crop_id')->nullable()->constrained('crops')->restrictOnDelete();
            $table->foreignUuid('crop_variety_id')->nullable()->constrained('crop_varieties')->restrictOnDelete();
            $table->string('name_bn', 100);
            $table->string('name_en', 100);
            // The unit people tell it in: kg, maund (40 kg), piece, hali (4 pieces), hundred (100 pieces), litre.
            $table->string('unit', 10)->default('kg');
            // Grade words, one a line; the first is the usual one, and only its prices count in the figures.
            $table->text('grades')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->index(['is_active', 'position']);
            $table->index('crop_id');
        });

        Schema::create('price_markets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name_bn', 100);
            $table->string('name_en', 100)->nullable();
            // haat, bazar, arat, city (wholesale market of a city).
            $table->string('type', 10)->default('haat');
            $table->foreignUuid('upazila_id')->constrained('upazilas')->restrictOnDelete();
            // Copied from the upazila, so an area is asked for in one step.
            $table->foreignUuid('district_id')->constrained('districts')->restrictOnDelete();
            $table->foreignUuid('division_id')->constrained('divisions')->restrictOnDelete();
            // Days it sits: 0 Sunday to 6 Saturday; null = every day.
            $table->jsonb('days')->nullable();
            // proposed, active, closed, refused.
            $table->string('state', 10)->default('active');
            $table->string('reason', 300)->nullable();
            $table->foreignUuid('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->integer('position')->default(0);
            $table->timestamps();

            $table->index(['state', 'district_id']);
            $table->index(['state', 'upazila_id']);
            $table->index('division_id');
        });

        // What is sold at a market: the rows of its sheet. None = every subject.
        Schema::create('price_market_subjects', function (Blueprint $table) {
            $table->foreignUuid('price_market_id')->constrained('price_markets')->cascadeOnDelete();
            $table->foreignUuid('price_subject_id')->constrained('price_subjects')->cascadeOnDelete();
            $table->primary(['price_market_id', 'price_subject_id']);
            $table->index('price_subject_id');
        });

        Schema::create('price_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('form_key')->nullable()->unique();
            $table->string('name', 200);
            $table->integer('rows')->default(0);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // People whose reports count as checked: made by an admin.
        Schema::create('price_reporters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('market_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('price_subject_id')->constrained('price_subjects')->restrictOnDelete();
            $table->foreignUuid('price_market_id')->constrained('price_markets')->restrictOnDelete();
            // farm (at the farm), wholesale, retail.
            $table->string('kind', 10);
            // '' = the usual grade.
            $table->string('grade', 40)->default('');
            $table->date('day');
            // As it was told: the unit and the sums in paisa for one such unit.
            $table->string('unit', 10);
            $table->bigInteger('told_low_paisa');
            $table->bigInteger('told_high_paisa');
            // Thousandths of a paisa for one base unit (kg, piece, litre): exact for all units above.
            $table->bigInteger('low_milli');
            $table->bigInteger('high_milli');
            $table->bigInteger('middle_milli');
            // admin, reporter, person, file, service.
            $table->string('source', 10);
            // waiting (does not count yet), new (counts, marked as told by people), checked, refused.
            $table->string('state', 10);
            // far, first, person: why it waits.
            $table->string('waits_for', 10)->nullable();
            $table->string('note', 300)->nullable();
            $table->string('reason', 300)->nullable();
            // Who told it; emptied after some months for people.
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->foreignUuid('price_file_id')->nullable()->constrained('price_files')->nullOnDelete();
            $table->uuid('form_key')->nullable()->unique();
            // A corrected row stays and points at the new one.
            $table->timestamp('replaced_at')->nullable();
            $table->uuid('replaced_by_id')->nullable();
            $table->timestamps();

            $table->index(['price_subject_id', 'day', 'price_market_id']);
            $table->index(['price_market_id', 'day']);
            $table->index(['state', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('replaced_by_id');
        });

        DB::statement('alter table market_prices add constraint market_prices_low_high check (told_low_paisa > 0 and told_high_paisa >= told_low_paisa and low_milli > 0 and high_milli >= low_milli)');
        // One standing price of the office for a market, subject, kind, grade and day; and one of each person.
        DB::statement("create unique index market_prices_one_office on market_prices (price_market_id, price_subject_id, kind, grade, day) where replaced_at is null and state = 'checked' and source in ('admin', 'file', 'service')");
        DB::statement("create unique index market_prices_one_person on market_prices (user_id, price_market_id, price_subject_id, kind, grade, day) where replaced_at is null and state <> 'refused' and source in ('person', 'reporter')");
    }

    public function down(): void
    {
        foreach (['market_prices', 'price_reporters', 'price_files', 'price_market_subjects', 'price_markets', 'price_subjects'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
