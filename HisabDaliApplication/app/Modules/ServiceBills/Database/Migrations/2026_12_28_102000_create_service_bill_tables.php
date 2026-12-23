<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** M81.09, M81.08 The bill of a job or of a late cancel, its lines, and the money taken for it. Added by hand (batch 23). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // SI-26-000001, one series for all of HisabDali.
            $table->string('number', 24)->unique();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->restrictOnDelete();
            // work: what the job came to; cancel: the charge for a late cancel (M81.08).
            $table->string('kind', 8)->default('work');
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('provider_name', 100);
            // due, part, paid, let_off; nothing to pay counts as paid.
            $table->string('state', 8)->default('due');
            // The parts of the total: labour or fixed price, parts, the visit, the charge of a late cancel, and HisabDali's fee for the buyer (service_fee).
            $table->bigInteger('labour_paisa')->default(0);
            $table->bigInteger('parts_paisa')->default(0);
            $table->bigInteger('visit_paisa')->default(0);
            $table->bigInteger('cancel_paisa')->default(0);
            $table->bigInteger('service_fee_paisa')->default(0);
            $table->bigInteger('total_paisa');
            $table->bigInteger('paid_paisa')->default(0);
            $table->bigInteger('let_off_paisa')->default(0);
            // What HisabDali gets of it; written into the seller's ledger (M18.05) with the bill.
            $table->integer('commission_bp')->default(0);
            $table->bigInteger('commission_base_paisa')->default(0);
            $table->bigInteger('commission_paisa')->default(0);
            $table->bigInteger('vat_paisa')->default(0);
            $table->bigInteger('job_fee_paisa')->default(0);
            $table->timestamp('issued_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('let_off_at')->nullable();
            $table->foreignUuid('let_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('let_off_why', 250)->nullable();
            $table->timestamps();

            $table->unique(['service_booking_id', 'kind']);
            $table->index(['business_id', 'state', 'issued_at']);
            $table->index(['user_id', 'state']);
        });

        Schema::create('service_bill_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_bill_id')->constrained('service_bills')->cascadeOnDelete();
            // work (the booked option), labour, part, visit, cancel, fee.
            $table->string('kind', 10);
            $table->string('name_bn', 200);
            $table->string('name_en', 200)->nullable();
            $table->string('unit', 30)->nullable();
            $table->decimal('qty', 10, 3)->default(1);
            $table->bigInteger('unit_paisa');
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->smallInteger('position')->default(0);

            $table->index(['service_bill_id', 'position']);
        });

        Schema::create('service_bill_payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_bill_id')->constrained('service_bills')->restrictOnDelete();
            // cash, bkash, nagad: into the provider's hand; online: through HisabDali's gateway (M18).
            $table->string('method', 10);
            $table->bigInteger('amount_paisa');
            $table->string('reference', 60)->nullable();
            $table->timestamp('taken_at');
            $table->foreignUuid('taken_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('online_payment_id')->nullable()->constrained('online_payments')->restrictOnDelete();
            // Written by mistake: it stays, and does not count any more.
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undone_why', 250)->nullable();
            $table->uuid('form_key')->unique();
            $table->timestamp('created_at')->nullable();

            $table->index(['service_bill_id', 'taken_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE service_bills ADD CONSTRAINT service_bills_check CHECK (kind IN ('work', 'cancel') AND state IN ('due', 'part', 'paid', 'let_off') AND total_paisa >= 0 AND total_paisa = labour_paisa + parts_paisa + visit_paisa + cancel_paisa + service_fee_paisa AND paid_paisa >= 0 AND let_off_paisa >= 0 AND paid_paisa + let_off_paisa <= total_paisa AND commission_bp BETWEEN 0 AND 10000 AND commission_paisa >= 0)");
            DB::statement("ALTER TABLE service_bill_lines ADD CONSTRAINT service_bill_lines_check CHECK (kind IN ('work', 'labour', 'part', 'visit', 'cancel', 'fee') AND qty > 0 AND amount_paisa >= 0)");
            DB::statement("ALTER TABLE service_bill_payments ADD CONSTRAINT service_bill_payments_check CHECK (method IN ('cash', 'bkash', 'nagad', 'online') AND amount_paisa > 0 AND (method = 'online') = (online_payment_id IS NOT NULL))");
            DB::statement('CREATE UNIQUE INDEX service_bill_payments_online_once ON service_bill_payments (online_payment_id) WHERE online_payment_id IS NOT NULL');
        }
    }

    public function down(): void
    {
        foreach (['service_bill_payments', 'service_bill_lines', 'service_bills'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
