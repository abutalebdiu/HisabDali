<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M21.03 Products put in front in the shop, for a price paid by hand and
 * checked by an admin (like big_listing_fees), or free by the admin. The
 * price of a day is what the settings said when it was asked for.
 * featured_days counts views and presses of a day, nothing about who.
 * Added by hand (batch 18).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('featured_listings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignUuid('online_listing_id')->constrained('online_listings')->restrictOnDelete();
            $table->string('place', 10);
            // Days in Asia/Dhaka, both included; moved on when it is approved after the first day asked for.
            $table->date('from_on');
            $table->date('to_on');
            $table->integer('days');
            $table->boolean('is_free')->default(false);
            $table->bigInteger('day_paisa')->default(0);
            $table->bigInteger('fee_paisa')->default(0);
            $table->string('state', 10)->default('waiting');
            // Not shown for now although its days run: no advertisement licence, or a category that may not.
            $table->string('hold_reason', 20)->nullable();
            // When it was shown last (microseconds): the one that waited longest is next.
            $table->bigInteger('last_turn')->default(0);
            $table->string('method', 10)->nullable();
            $table->text('sender_account')->nullable();
            $table->string('sender_last4', 4)->nullable();
            $table->string('txn_id', 30)->nullable();
            // When the admin typed the ID from the provider's statement, the seller's one is kept here.
            $table->string('txn_id_claimed', 30)->nullable();
            $table->date('paid_on')->nullable();
            $table->bigInteger('received_paisa')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('stop_reason', 200)->nullable();
            $table->foreignUuid('stopped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('stopped_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['method', 'txn_id']);
            $table->index(['state', 'place', 'from_on', 'to_on']);
            $table->index(['business_id', 'created_at']);
        });

        Schema::create('featured_days', function (Blueprint $table) {
            $table->foreignUuid('featured_listing_id')->constrained('featured_listings')->cascadeOnDelete();
            $table->date('day');
            $table->integer('views')->default(0);
            $table->integer('presses')->default(0);

            $table->primary(['featured_listing_id', 'day']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE featured_listings ADD CONSTRAINT featured_listings_place_check CHECK (place IN ('home', 'category', 'search'))");
            DB::statement("ALTER TABLE featured_listings ADD CONSTRAINT featured_listings_state_check CHECK (state IN ('waiting', 'approved', 'rejected', 'stopped', 'ended'))");
            DB::statement("ALTER TABLE featured_listings ADD CONSTRAINT featured_listings_method_check CHECK (method IS NULL OR method IN ('bkash', 'nagad', 'bank', 'cash'))");
            DB::statement('ALTER TABLE featured_listings ADD CONSTRAINT featured_listings_days_check CHECK (days > 0 AND to_on = from_on + (days - 1))');
            // Paid with a sum and an ID, or free with neither.
            DB::statement('ALTER TABLE featured_listings ADD CONSTRAINT featured_listings_fee_check CHECK ((is_free AND fee_paisa = 0 AND txn_id IS NULL) OR (NOT is_free AND fee_paisa > 0 AND fee_paisa = day_paisa * days AND txn_id IS NOT NULL AND method IS NOT NULL))');
            DB::statement("ALTER TABLE featured_listings ADD CONSTRAINT featured_listings_reason_check CHECK ((state <> 'rejected' OR note IS NOT NULL) AND (state <> 'stopped' OR stop_reason IS NOT NULL))");
            // One product is asked for or shown once in a place.
            DB::statement("CREATE UNIQUE INDEX featured_listings_one_open ON featured_listings (online_listing_id, place) WHERE state IN ('waiting', 'approved')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('featured_days');
        Schema::dropIfExists('featured_listings');
    }
};
