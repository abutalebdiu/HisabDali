<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M55.03, M55.04 What a tenant is charged for beside the rent, the bills, and
 * who gets SMS about them (batch 34). Sums and words are encrypted; the money
 * itself stands in the vouchers. Nothing that is owed is kept here. Made with
 * "php artisan hisab:crud rent_charges" and "rent_bills", then edited by hand;
 * written by App\Modules\RentCharges and App\Modules\RentBills only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rent_charges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('unit_id')->constrained('rent_units', 'asset_id')->cascadeOnDelete();
            $table->string('kind', 12);
            $table->string('way', 8);
            $table->foreignUuid('meter_id')->nullable()->constrained('meters')->nullOnDelete();
            // In a unit that is shared: alike, by people, or each the whole.
            $table->string('split', 8)->default('alike');
            $table->char('from_month', 7);
            // The last month; empty = goes on.
            $table->char('until_month', 7)->nullable();
            // Encrypted: sum of a month, own name.
            $table->text('data_enc')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'unit_id']);
        });

        Schema::create('rent_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tenancy_id')->constrained('rent_tenancies')->cascadeOnDelete();
            $table->char('month', 7);
            $table->string('kind', 8)->default('month');
            $table->foreignUuid('voucher_id')->constrained('vouchers')->cascadeOnDelete();
            $table->date('due_on');
            // Ids of the readings of a meter that stand on it: each is charged once.
            $table->jsonb('readings')->nullable();
            // Encrypted: the lines as they were, a reduction, words.
            $table->text('data_enc')->nullable();
            $table->uuid('form_key')->nullable();
            // Its voucher was taken back, from whatever page.
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'month']);
            $table->index('voucher_id');
            $table->unique(['business_id', 'form_key']);
        });

        // Who said yes to SMS about the own rent; a row is a yes.
        Schema::create('rent_sms_yes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->date('agreed_on');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'party_id']);
        });

        Schema::create('rent_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->string('kind', 10);
            // A receipt goes once; a reminder once a day to one person.
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->cascadeOnDelete();
            $table->date('day');
            $table->string('state', 10);
            $table->foreignUuid('sms_message_id')->nullable()->constrained('sms_messages')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'voucher_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE rent_charges ADD CONSTRAINT rent_charges_check CHECK (kind IN ('power', 'gas', 'water', 'service', 'internet', 'garbage', 'other') AND way IN ('fixed', 'meter', 'typed', 'self') AND split IN ('alike', 'people', 'each') AND (until_month IS NULL OR until_month >= from_month))");
            DB::statement("CREATE UNIQUE INDEX rent_charges_one_unique ON rent_charges (unit_id, kind) WHERE until_month IS NULL AND kind <> 'other'");
            DB::statement("ALTER TABLE rent_bills ADD CONSTRAINT rent_bills_check CHECK (kind IN ('month', 'extra', 'last'))");
            DB::statement("CREATE UNIQUE INDEX rent_bills_month_unique ON rent_bills (tenancy_id, month) WHERE kind = 'month' AND undone_at IS NULL");
            DB::statement("CREATE UNIQUE INDEX rent_messages_day_unique ON rent_messages (business_id, party_id, day) WHERE kind = 'reminder'");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rent_messages');
        Schema::dropIfExists('rent_sms_yes');
        Schema::dropIfExists('rent_bills');
        Schema::dropIfExists('rent_charges');
    }
};
