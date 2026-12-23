<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M42.03 The bill of a salon. The money is an ordinary POS sale (M14);
 * salon_bills and salon_bill_lines keep what the sale does not know: the
 * visit, who did each service, the package a use came out of and what the
 * card took off. salon_package_uses is one use of a package on a bill.
 * Written only by App\Modules\SalonBills\Support\Bills. Added by hand
 * (batch 26).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salon_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // The sale (SL-...): number, money and stock are there.
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->restrictOnDelete();
            // Uses of packages paid out of 2160 (PV-...).
            $table->foreignUuid('package_voucher_id')->nullable()->unique()->constrained('vouchers')->restrictOnDelete();
            $table->uuid('outlet_id')->nullable();
            // The visit (M42.02), without a foreign key: that table is made by another module.
            $table->uuid('appointment_id')->nullable();
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->string('customer_name', 100)->nullable(); // a walk-in who gave only a name
            $table->foreignUuid('card_term_id')->nullable()->constrained('salon_card_terms')->nullOnDelete();
            $table->date('day');
            $table->string('state', 10)->default('open'); // open, reversed
            $table->string('source', 10)->default('bill'); // bill (made here), pos (sold at the plain counter, staff written later)
            $table->bigInteger('total_paisa');
            $table->bigInteger('discount_paisa')->default(0);
            $table->bigInteger('card_paisa')->default(0);
            $table->bigInteger('package_paisa')->default(0);
            $table->bigInteger('vat_paisa')->default(0);
            $table->bigInteger('tendered_paisa')->default(0);
            $table->bigInteger('change_paisa')->default(0);
            $table->uuid('form_key');
            $table->timestamp('reversed_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'day']);
            $table->index(['business_id', 'party_id', 'day']);
        });

        Schema::create('salon_bill_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('salon_bill_id')->constrained('salon_bills')->cascadeOnDelete();
            $table->smallInteger('line_no');
            $table->foreignUuid('voucher_line_id')->nullable()->unique()->constrained('voucher_lines')->restrictOnDelete();
            $table->string('kind', 10); // service, goods
            $table->foreignUuid('service_id')->nullable()->constrained('salon_services')->restrictOnDelete();
            $table->foreignUuid('item_id')->constrained('items')->restrictOnDelete();
            $table->foreignUuid('staff_id')->nullable()->constrained('salon_staff')->restrictOnDelete();
            $table->uuid('appointment_line_id')->nullable();
            $table->string('name', 200);
            $table->decimal('qty', 14, 3)->default(1);
            $table->foreignUuid('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->bigInteger('price_paisa');            // for one, before anything is taken off
            $table->bigInteger('discount_paisa')->default(0); // the card's part, its own and its part of the bill's
            $table->bigInteger('card_paisa')->default(0); // of that, taken off by the card
            $table->bigInteger('net_paisa');              // what is income of it: without VAT
            $table->bigInteger('vat_paisa')->default(0);
            $table->foreignUuid('package_id')->nullable()->constrained('salon_packages')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['salon_bill_id', 'line_no']);
            $table->index(['business_id', 'kind', 'staff_id']);
            $table->index(['service_id']);
        });

        Schema::create('salon_package_uses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('package_id')->constrained('salon_packages')->restrictOnDelete();
            $table->foreignUuid('package_line_id')->constrained('salon_package_lines')->restrictOnDelete();
            $table->foreignUuid('salon_bill_line_id')->unique()->constrained('salon_bill_lines')->cascadeOnDelete();
            $table->date('day');
            $table->bigInteger('paisa');
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['package_id', 'day']);
            $table->index('package_line_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE salon_bills ADD CONSTRAINT salon_bills_state_check CHECK (state IN ('open', 'reversed') AND source IN ('bill', 'pos'))");
            // One bill that stands for one visit.
            DB::statement("CREATE UNIQUE INDEX salon_bills_one_per_visit ON salon_bills (appointment_id) WHERE appointment_id IS NOT NULL AND state = 'open'");
            DB::statement("ALTER TABLE salon_bill_lines ADD CONSTRAINT salon_bill_lines_kind_check CHECK (kind IN ('service', 'goods') AND (kind = 'goods' OR service_id IS NOT NULL) AND net_paisa >= 0 AND qty > 0)");
        }
    }

    public function down(): void
    {
        foreach (['salon_package_uses', 'salon_bill_lines', 'salon_bills'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
