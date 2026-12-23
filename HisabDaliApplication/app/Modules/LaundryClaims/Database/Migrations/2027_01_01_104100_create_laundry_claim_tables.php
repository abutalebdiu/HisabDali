<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M43.05 Clothes that cannot be found or were spoilt: what happened, what was
 * agreed, and the vouchers (LM-...) it was paid with. Whether a payment
 * stands is read from its voucher. Written only by
 * App\Modules\LaundryClaims\Support\Claims. Added by hand (batch 27).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laundry_claims', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->unsignedInteger('no'); // own running number of the business
            $table->foreignUuid('order_id')->constrained('laundry_orders')->restrictOnDelete();
            $table->foreignUuid('line_id')->constrained('laundry_order_lines')->restrictOnDelete();
            // Without a piece: something of clothes taken in by weight.
            $table->foreignUuid('piece_id')->nullable()->constrained('laundry_pieces')->restrictOnDelete();
            $table->foreignUuid('garment_id')->nullable()->constrained('laundry_garments')->nullOnDelete();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->string('kind', 10); // missing, damaged, colour, shrunk, other
            $table->string('note', 500)->nullable();
            $table->date('seen_on');
            $table->string('photo_path', 200)->nullable();
            // What the customer says: worth, and how old it is.
            $table->bigInteger('worth_paisa')->nullable();
            $table->unsignedSmallInteger('age_months')->nullable();
            // What the rule of the business came to, and how (times, age).
            $table->bigInteger('proposed_paisa')->nullable();
            $table->string('proposed_how', 10)->nullable();
            $table->string('state', 10)->default('open'); // open, agreed, settled, refused, found
            $table->bigInteger('agreed_paisa')->default(0);
            // The charge for washing it, let off: before the bill, by a return on the bill, or paid with the rest.
            $table->bigInteger('letoff_paisa')->default(0);
            $table->string('letoff_how', 10)->nullable();
            $table->foreignUuid('letoff_voucher_id')->nullable()->constrained('vouchers')->restrictOnDelete();
            $table->string('reason', 250)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'no']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'seen_on']);
            $table->index(['business_id', 'seen_on']);
            $table->index('order_id');
            $table->index('line_id');
        });

        Schema::create('laundry_claim_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('claim_id')->constrained('laundry_claims')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            $table->bigInteger('money_paisa')->default(0);
            // Put on the customer's account: against what is owed now or later.
            $table->bigInteger('credit_paisa')->default(0);
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index('claim_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE laundry_claims ADD CONSTRAINT laundry_claims_check CHECK (kind IN ('missing', 'damaged', 'colour', 'shrunk', 'other') AND state IN ('open', 'agreed', 'settled', 'refused', 'found') AND agreed_paisa >= 0 AND letoff_paisa >= 0 AND (letoff_how IS NULL OR letoff_how IN ('bill', 'return', 'claim')))");
            DB::statement('ALTER TABLE laundry_claim_payments ADD CONSTRAINT laundry_claim_payments_check CHECK (money_paisa >= 0 AND credit_paisa >= 0 AND money_paisa + credit_paisa > 0)');
            // One claim that is not refused and not closed by finding, for one piece; for clothes by weight one for the line.
            DB::statement("CREATE UNIQUE INDEX laundry_claims_one_per_piece ON laundry_claims (piece_id) WHERE piece_id IS NOT NULL AND state IN ('open', 'agreed', 'settled')");
            DB::statement("CREATE UNIQUE INDEX laundry_claims_one_per_line ON laundry_claims (line_id) WHERE piece_id IS NULL AND state IN ('open', 'agreed', 'settled')");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('laundry_claim_payments');
        Schema::dropIfExists('laundry_claims');
    }
};
