<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M30.02 Animals, flocks and ponds of a farm. A unit is an asset (animal,
 * animal_group, pond) with what only animals and ponds have; a batch is an
 * operation (flock, fish_cycle) in a group or pond; everything that happens
 * is one row of livestock_records. How many are alive is never stored: it is
 * the sum of "heads" of the rows that stand. Written only by
 * App\Modules\Livestock\Support\{Units, Batches, Heads, Records}. M57 to M59
 * and M85 build on the same tables. Added by hand (batch 25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('livestock_units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->unique()->constrained('assets');
            // The same form sent twice is one unit.
            $table->uuid('form_key');
            // animal, group or pond: goes with the type of the asset.
            $table->string('form', 6);
            // cow, buffalo, goat, sheep, chicken, duck, pigeon, fish, other (config livestock.kinds).
            $table->string('kind', 20);
            // What stands on the ear tag or ring.
            $table->string('tag', 40)->nullable();
            $table->string('sex', 6)->nullable();
            $table->string('breed', 80)->nullable();
            $table->string('colour', 60)->nullable();
            $table->date('born_on')->nullable();
            // Worked out from "about so old".
            $table->boolean('born_about')->default(false);
            $table->uuid('mother_unit_id')->nullable();
            // bought, born or had (was there before HisabDali).
            $table->string('got', 6)->default('had');
            $table->date('got_on');
            // A pond on lease: until when (the terms and dates of the rent come with M85.01).
            $table->date('lease_to')->nullable();
            // Picture on the private disk, drawn again without place data.
            $table->string('photo_path', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'form']);
            $table->index('mother_unit_id');
        });

        Schema::table('livestock_units', fn (Blueprint $table) => $table->foreign('mother_unit_id')->references('id')->on('livestock_units')->nullOnDelete());

        Schema::create('livestock_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_unit_id')->constrained('livestock_units');
            // Name, code, days and state live on the operation.
            $table->foreignUuid('operation_id')->unique()->constrained('operations');
            $table->uuid('form_key');
            $table->string('breed', 80)->nullable();
            // How old they were on the first day.
            $table->unsignedSmallInteger('age_days')->nullable();
            // From where, in words (hatchery, market, neighbour).
            $table->string('source', 120)->nullable();
            // The unit's id while the cycle of a pond runs: a pond has one cycle at a time.
            $table->uuid('running_pond_id')->nullable()->unique();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index('livestock_unit_id');
        });

        // The kinds of fish in one cycle (or of birds in one batch).
        Schema::create('livestock_batch_kinds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_batch_id')->constrained('livestock_batches')->cascadeOnDelete();
            $table->string('name', 60);
            // Without spaces and capitals, so that one kind is not there twice.
            $table->string('name_key', 60);
            $table->smallInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['livestock_batch_id', 'name_key']);
        });

        Schema::create('livestock_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('livestock_unit_id')->constrained('livestock_units');
            // The batch or cycle it belongs to; empty for an animal and for the pond itself.
            $table->foreignUuid('livestock_batch_id')->nullable()->constrained('livestock_batches');
            $table->foreignUuid('livestock_batch_kind_id')->nullable()->constrained('livestock_batch_kinds')->nullOnDelete();
            // in, out, death, count (these carry heads), feed, treatment, vaccine, worming, weight, birth, breeding, milk, eggs, water, note.
            $table->string('kind', 12);
            // in: bought, had, born; out: sold, given, home, other.
            $table->string('why', 8)->nullable();
            $table->date('done_on');
            // More (+) or fewer (-) of them; 0 when the number does not change.
            $table->integer('heads')->default(0);
            // Feed: how much; weight: kg of one on average; milk: litres; eggs: good ones; in and out: kg together.
            $table->decimal('qty', 15, 3)->nullable();
            $table->string('unit', 20)->nullable();
            // What it cost, as written; the money itself is in the voucher.
            $table->bigInteger('cost_paisa')->nullable();
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            // Vaccine, worming, breeding: the next or expected day, its reminder, and the record that answered it.
            $table->date('next_on')->nullable();
            $table->foreignUuid('schedule_id')->nullable()->constrained('schedules')->nullOnDelete();
            $table->uuid('answered_by')->nullable();
            $table->timestamp('next_dropped_at')->nullable();
            // Treatment: the last of the days on which milk, meat, eggs or fish must not be sold (each one in details.wait).
            $table->date('wait_until')->nullable();
            $table->jsonb('details')->default('{}');
            // One form may write several rows (the daily sheet).
            $table->uuid('form_key');
            $table->smallInteger('line_no')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key', 'line_no']);
            $table->index(['livestock_unit_id', 'done_on']);
            $table->index(['livestock_batch_id', 'kind', 'done_on']);
            $table->index(['business_id', 'done_on']);
            $table->index(['business_id', 'wait_until']);
        });

        Schema::table('livestock_records', fn (Blueprint $table) => $table->foreign('answered_by')->references('id')->on('livestock_records')->nullOnDelete());

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE livestock_units ADD CONSTRAINT livestock_units_check CHECK (form IN ('animal', 'group', 'pond') AND got IN ('bought', 'born', 'had') AND (sex IS NULL OR sex IN ('female', 'male')))");
            DB::statement("ALTER TABLE livestock_records ADD CONSTRAINT livestock_records_check CHECK (jsonb_typeof(details) = 'object' AND (cost_paisa IS NULL OR cost_paisa >= 0) AND (qty IS NULL OR qty >= 0))");
            DB::statement("ALTER TABLE livestock_records ADD CONSTRAINT livestock_records_heads_check CHECK ((kind = 'in' AND heads >= 0) OR (kind IN ('out', 'death') AND heads <= 0) OR kind = 'count' OR (kind = 'birth' AND heads >= 0) OR heads = 0)");
        }
    }

    public function down(): void
    {
        foreach (['livestock_records', 'livestock_batch_kinds', 'livestock_batches', 'livestock_units'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
