<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M44.01 What a travel agency offers (batch 27).
 *
 * travel_packages is the offer without a day; travel_groups the same offer
 * on a day of departure, with seats (an operation of type travel_group holds
 * its number and its state); travel_prices the prices of a group. A booking
 * (M44.03) writes its own price down, so a change here never reaches it.
 * Seats that are taken are never stored: they are counted from the bookings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_packages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // hajj, umrah, tour, other.
            $table->string('kind', 10);
            $table->string('name', 120);
            $table->unsignedSmallInteger('days');
            $table->unsignedSmallInteger('nights')->nullable();
            $table->string('places', 200)->nullable();
            // Short lines, one thing on each.
            $table->text('includes')->nullable();
            $table->text('excludes')->nullable();
            $table->text('description')->nullable();
            // Written by the agency itself.
            $table->text('terms')->nullable();
            // Which papers a traveller needs for it (a tour inside the country needs none).
            $table->boolean('needs_passport')->default(true);
            $table->boolean('needs_visa')->default(true);
            $table->boolean('needs_vaccine')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'active', 'kind']);
        });

        Schema::create('travel_groups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('package_id')->constrained('travel_packages')->cascadeOnDelete();
            $table->string('name', 120);
            $table->date('departs_on');
            $table->date('returns_on');
            $table->unsignedSmallInteger('seats');
            $table->date('book_until')->nullable();
            $table->boolean('booking_open')->default(true);
            // The operation's status: planned, active, travelling, completed, cancelled.
            $table->string('state', 20)->default('planned');
            $table->string('notes', 500)->nullable();
            $table->uuid('form_key')->nullable()->unique();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'state', 'departs_on']);
            $table->index('package_id');
        });

        Schema::create('travel_prices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('group_id')->constrained('travel_groups')->cascadeOnDelete();
            // "৪ জনের রুম"; null when there is one price only.
            $table->string('name', 80)->nullable();
            // adult, child, infant.
            $table->string('for_whom', 10)->default('adult');
            // An infant may travel without a seat of its own.
            $table->boolean('takes_seat')->default(true);
            $table->unsignedBigInteger('price_paisa');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
            $table->index(['group_id', 'active', 'sort']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE travel_groups ADD CONSTRAINT travel_groups_days CHECK (returns_on >= departs_on)');
            DB::statement('ALTER TABLE travel_groups ADD CONSTRAINT travel_groups_seats CHECK (seats >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_prices');
        Schema::dropIfExists('travel_groups');
        Schema::dropIfExists('travel_packages');
    }
};
