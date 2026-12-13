<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M22.07 SMS balance of a business and M22.06 its entries (SRS R1 Part 7
 * §7.7, §7.8). Written by hand (the SMS contract of batch 5): the SRS calls
 * these sms_balances and sms_balance_ledger; the batch contract names them
 * sms_wallets and sms_wallet_entries, and other modules code against that.
 *
 * The balance is counted in SMS segments, not money. It changes only
 * through App\Modules\Sms\Support\SmsWallet and BusinessSms, each change
 * with one entry row that keeps the balance after it. The balance can never
 * go below 0 (BR-M22.07-01, a database CHECK). alert_level remembers the
 * last low-balance alert so the owner gets one alert per crossing
 * (BR-M22.07-03). Primary keys are UUIDs (SRS Part 1 D-4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sms_wallets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->unique()->constrained()->restrictOnDelete();
            // SMS segments left.
            $table->integer('balance')->default(0);
            // null, low or empty: the last alert sent (BR-M22.07-03).
            $table->string('alert_level', 5)->nullable();
            $table->timestamp('alerted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sms_wallet_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            // Segments added (above 0) or taken (below 0).
            $table->integer('change');
            // purchase, grant, send, refund, adjust, expire
            $table->string('reason', 10);
            // What caused it: an sms_messages row, an order, a grant ... (getMorphClass() and key).
            $table->string('ref_type', 120)->nullable();
            $table->string('ref_id', 40)->nullable();
            $table->integer('balance_after');
            $table->string('note', 200)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'created_at']);
            $table->index(['ref_type', 'ref_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sms_wallets ADD CONSTRAINT sms_wallets_balance_check CHECK (balance >= 0)');
            DB::statement("ALTER TABLE sms_wallets ADD CONSTRAINT sms_wallets_alert_level_check CHECK (alert_level IS NULL OR alert_level IN ('low', 'empty'))");
            DB::statement("ALTER TABLE sms_wallet_entries ADD CONSTRAINT sms_wallet_entries_reason_check CHECK (reason IN ('purchase', 'grant', 'send', 'refund', 'adjust', 'expire'))");
            DB::statement('ALTER TABLE sms_wallet_entries ADD CONSTRAINT sms_wallet_entries_change_check CHECK (change <> 0)');
            DB::statement('ALTER TABLE sms_wallet_entries ADD CONSTRAINT sms_wallet_entries_balance_after_check CHECK (balance_after >= 0)');
            // Sending and expiry take segments; every other reason adds them.
            DB::statement("ALTER TABLE sms_wallet_entries ADD CONSTRAINT sms_wallet_entries_sign_check CHECK ((reason IN ('send', 'expire')) = (change < 0))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sms_wallet_entries');
        Schema::dropIfExists('sms_wallets');
    }
};
