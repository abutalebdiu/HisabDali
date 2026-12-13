<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M10.01 Parties (contacts) and M10.04 party roles (SRS R1 Part 3b M07.01, Part 4a M10.01, M10.04).
 * Primary key is a UUID (SRS Part 1 D-4).
 *
 * Build note BN-09: until the ledger (M13.08 opening vouchers, M13.11
 * party_balances) exists, the earlier balance is kept on the party row
 * (opening_side, opening_amount, opening_date, opening_note). When the
 * ledger arrives these move into one opening_balance voucher per party.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parties', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The business this record belongs to (SRS M02.04: one business never sees another's data).
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            // +8801XXXXXXXXX; unique among the business's active parties (BR-M07.01-02, checked in the form).
            $table->string('mobile', 20)->nullable();
            $table->string('village', 100)->nullable();
            $table->string('address', 250)->nullable();
            $table->string('notes', 500)->nullable();
            $table->string('trade_name', 100)->nullable();
            // BN-09: earlier balance until the ledger exists. receive = পাবো (they owe us), pay = দেবো (we owe them).
            $table->string('opening_side', 10)->nullable();
            $table->decimal('opening_amount', 14, 2)->default(0);
            $table->date('opening_date')->nullable();
            $table->string('opening_note', 200)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('archived_at')->nullable();
            $table->index(['business_id', 'status', 'name']);
            $table->index(['business_id', 'mobile']);
            $table->timestamps();
        });

        Schema::create('party_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('party_id')->constrained('parties')->cascadeOnDelete();
            $table->string('role_key', 20);
            $table->unique(['party_id', 'role_key']);
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE parties ADD CONSTRAINT parties_status_check CHECK (status IN ('active', 'archived'))");
            DB::statement("ALTER TABLE parties ADD CONSTRAINT parties_opening_side_check CHECK (opening_side IS NULL OR opening_side IN ('receive', 'pay'))");
            DB::statement("ALTER TABLE party_roles ADD CONSTRAINT party_roles_key_check CHECK (role_key IN ('customer', 'supplier', 'worker', 'landlord', 'lender', 'borrower'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('party_roles');
        Schema::dropIfExists('parties');
    }
};
