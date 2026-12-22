<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M15.14 The fee for a vehicle in the shop, paid by hand and checked by an
 * admin like the payments of commission (seller_payments): the sender's
 * account encrypted, one transaction ID per method, one waiting payment for
 * a listing. fee_paisa and days are what the settings said when it was
 * sent. Added by hand (batch 17).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('big_listing_fees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignUuid('big_listing_id')->constrained('big_listings')->restrictOnDelete();
            $table->bigInteger('fee_paisa');
            $table->integer('days');
            $table->string('method', 10);
            $table->text('sender_account')->nullable();
            $table->string('sender_last4', 4)->nullable();
            $table->string('txn_id', 30);
            // When the admin typed the ID from the provider's statement, the seller's one is kept here.
            $table->string('txn_id_claimed', 30)->nullable();
            $table->date('paid_on');
            $table->string('state', 10)->default('pending');
            $table->bigInteger('received_paisa')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['method', 'txn_id']);
            $table->index(['state', 'created_at']);
            $table->index('business_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE big_listing_fees ADD CONSTRAINT big_listing_fees_method_check CHECK (method IN ('bkash', 'nagad', 'bank', 'cash'))");
            DB::statement("ALTER TABLE big_listing_fees ADD CONSTRAINT big_listing_fees_state_check CHECK (state IN ('pending', 'approved', 'rejected'))");
            DB::statement('ALTER TABLE big_listing_fees ADD CONSTRAINT big_listing_fees_sum_check CHECK (fee_paisa > 0 AND days > 0)');
            DB::statement("ALTER TABLE big_listing_fees ADD CONSTRAINT big_listing_fees_decision_check CHECK ((state <> 'rejected' OR note IS NOT NULL) AND (state <> 'approved' OR received_paisa > 0))");
            DB::statement("CREATE UNIQUE INDEX big_listing_fees_one_open ON big_listing_fees (big_listing_id) WHERE state = 'pending'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('big_listing_fees');
    }
};
