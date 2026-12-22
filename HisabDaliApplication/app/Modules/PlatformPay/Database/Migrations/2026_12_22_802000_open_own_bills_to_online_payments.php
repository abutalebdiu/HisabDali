<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M32.05 Payments of fee invoices, SMS orders and AI credit orders can come
 * from a payment company: the row says which online payment it is (one row
 * per payment, so money counts once), the lists of ways know cards and the
 * pretend gateway, a company's transaction ID may be longer than bKash's,
 * and nobody typed a sender. Added by hand (batch 16).
 */
return new class extends Migration
{
    private const OLD = ['invoice_payments' => "'bkash', 'nagad', 'bank', 'cash'", 'payment_claims' => "'bkash', 'nagad', 'bank'", 'ai_credit_payments' => "'bkash', 'nagad', 'bank'"];

    public function up(): void
    {
        foreach (self::OLD as $name => $ways) {
            Schema::table($name, fn (Blueprint $table) => $table->foreignUuid('online_payment_id')->nullable()->unique()->constrained('online_payments')->nullOnDelete());

            if (DB::getDriverName() === 'pgsql') {
                DB::statement("ALTER TABLE {$name} ALTER COLUMN txn_id TYPE varchar(100), ALTER COLUMN sender_account DROP NOT NULL");
                DB::statement("ALTER TABLE {$name} DROP CONSTRAINT IF EXISTS {$name}_method_check");
                DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_method_check CHECK (method IN ({$ways}, 'card', 'test'))");
                // Only a payment company leaves the sender out (and cash of a fee, as before).
                if ($name !== 'invoice_payments') {
                    DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_sender_check CHECK (sender_account IS NOT NULL OR online_payment_id IS NOT NULL) NOT VALID");
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::OLD as $name => $ways) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement("ALTER TABLE {$name} DROP CONSTRAINT IF EXISTS {$name}_method_check");
                DB::statement("ALTER TABLE {$name} DROP CONSTRAINT IF EXISTS {$name}_sender_check");

                // With money paid online in the table its rows stay as they are, and so do the wider column and the open list.
                if (DB::table($name)->whereIn('method', ['card', 'test'])->doesntExist()) {
                    DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_method_check CHECK (method IN ({$ways}))");
                }
                if (DB::table($name)->whereRaw('length(txn_id) > 30')->doesntExist()) {
                    DB::statement("ALTER TABLE {$name} ALTER COLUMN txn_id TYPE varchar(30)");
                }
                if ($name !== 'invoice_payments' && DB::table($name)->whereNull('sender_account')->doesntExist()) {
                    DB::statement("ALTER TABLE {$name} ALTER COLUMN sender_account SET NOT NULL");
                }
            }

            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('online_payment_id'));
        }
    }
};
