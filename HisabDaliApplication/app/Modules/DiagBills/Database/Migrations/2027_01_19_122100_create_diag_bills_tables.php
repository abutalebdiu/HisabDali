<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M77.02 Bills of a diagnostic centre, their tests and the money of them.
 * Which test somebody had can itself tell of an illness: no name, no mobile
 * and no word about a result is in here; who it was is only known through
 * chamber_patients, and only while the gate of names is open. Sums in paisa.
 * What is owed is worked out, never stored. Written by hand (batch 45): a
 * bill is no list-and-form table; written by App\Modules\DiagBills\Support\
 * Bills only, but ready_at and handed_at of a line by App\Modules\DiagReady.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('diag_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number'); // runs by business
            $table->date('day');
            $table->foreignUuid('patient_id')->nullable()->constrained('chamber_patients')->nullOnDelete();
            $table->uuid('referrer_id')->nullable(); // diag_referrers: its own migration makes the foreign key
            // Of the tests that stand: a test that is left out takes its price and its share of the discount along.
            $table->bigInteger('gross_paisa');
            $table->bigInteger('less_paisa')->default(0);
            $table->string('less_why', 10)->nullable(); // a fixed list
            $table->bigInteger('net_paisa');
            $table->timestampTz('ready_by')->nullable(); // when the papers were promised
            $table->string('state', 10)->default('open'); // open, cancelled
            $table->string('cancel_why', 15)->nullable(); // a fixed list
            $table->timestampTz('cancelled_at')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'number']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
            $table->index('patient_id');
            $table->index('referrer_id');
        });

        Schema::create('diag_bill_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('diag_bills')->cascadeOnDelete();
            $table->foreignUuid('test_id')->constrained('diag_tests')->restrictOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            // Name and price as they were on the day of the bill.
            $table->string('name', 120);
            $table->bigInteger('price_paisa');
            $table->bigInteger('less_paisa')->default(0); // its share of the discount, to the paisa
            $table->string('state', 10)->default('on'); // on, dropped
            $table->timestampTz('dropped_at')->nullable();
            // The state of the papers, never what is in them.
            $table->timestampTz('ready_at')->nullable();
            $table->timestampTz('handed_at')->nullable();
            $table->timestamps();
            $table->unique(['bill_id', 'test_id'], 'diag_bill_lines_once');
            $table->index(['business_id', 'state', 'ready_at']);
            $table->index('test_id');
        });

        Schema::create('diag_bill_money', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('diag_bills')->cascadeOnDelete();
            $table->string('kind', 5); // in, back
            $table->unsignedInteger('number'); // of the receipt, by business
            $table->date('day');
            $table->bigInteger('amount_paisa');
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            $table->foreignUuid('voucher_id')->constrained('vouchers')->restrictOnDelete();
            $table->timestampTz('undone_at')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'number']);
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
            $table->index('bill_id');
            $table->index('voucher_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE diag_bills ADD CONSTRAINT diag_bills_check CHECK (state IN ('open', 'cancelled') AND gross_paisa >= 0 AND less_paisa >= 0 AND net_paisa >= 0 AND net_paisa = gross_paisa - less_paisa AND (less_paisa = 0 OR less_why IS NOT NULL) AND (less_why IS NULL OR less_why IN ('poor', 'known', 'doctor', 'staff', 'other')) AND (state = 'cancelled') = (cancelled_at IS NOT NULL))");
            DB::statement("ALTER TABLE diag_bill_lines ADD CONSTRAINT diag_bill_lines_check CHECK (state IN ('on', 'dropped') AND price_paisa >= 0 AND less_paisa >= 0 AND less_paisa <= price_paisa AND (state = 'dropped') = (dropped_at IS NOT NULL) AND (handed_at IS NULL OR ready_at IS NOT NULL) AND (state = 'on' OR ready_at IS NULL))");
            DB::statement("ALTER TABLE diag_bill_money ADD CONSTRAINT diag_bill_money_check CHECK (kind IN ('in', 'back') AND amount_paisa > 0)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('diag_bill_money');
        Schema::dropIfExists('diag_bill_lines');
        Schema::dropIfExists('diag_bills');
    }
};
