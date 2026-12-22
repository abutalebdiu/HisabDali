<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 16. An online payment can be for more than an order: a fee invoice,
 * SMS or AI credit (M32.05); money can go back through the gateway itself
 * (M18.06): "sent" is asked for and not answered yet; and each gateway says
 * who sends the sellers their money (M18.08): the provider that keeps it
 * (settle_mode provider), or HisabDali with a written legal answer (platform).
 */
return new class extends Migration
{
    private const REASONS = "'called_off', 'came_back', 'less', 'returned', 'late', 'double', 'refused'";

    public function up(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            // order, or what of HisabDali's own is paid: invoice, sms, ai_credit.
            $table->string('purpose', 12)->default('order');
            $table->uuid('about_id')->nullable();
            // The business it is paid for, when it is HisabDali's own.
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->index(['purpose', 'about_id']);
        });

        Schema::table('payment_gateways', function (Blueprint $table) {
            $table->boolean('fees_enabled')->default(false);
            $table->boolean('refunds_by_api')->default(false);
            $table->boolean('refunds_auto')->default(false);
            $table->string('settle_mode', 10)->default('provider');
            $table->string('legal_no', 100)->nullable();
            $table->date('legal_on')->nullable();
        });

        Schema::table('payment_refunds', function (Blueprint $table) {
            // manual: an admin wrote it down; gateway: we asked the gateway's server.
            $table->string('via', 8)->nullable();
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestamp('asked_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->string('gateway_ref', 100)->nullable();
            $table->string('problem', 200)->nullable();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE online_payments ALTER COLUMN shop_order_id DROP NOT NULL');
            DB::statement("ALTER TABLE online_payments ADD CONSTRAINT online_payments_purpose_check CHECK (purpose IN ('order', 'invoice', 'sms', 'ai_credit') AND (purpose = 'order') = (shop_order_id IS NOT NULL) AND (purpose = 'order') = (about_id IS NULL))");
            DB::statement("ALTER TABLE payment_gateways ADD CONSTRAINT payment_gateways_settle_check CHECK (settle_mode IN ('provider', 'platform'))");
            DB::statement('ALTER TABLE payment_refunds DROP CONSTRAINT IF EXISTS payment_refunds_check');
            DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_check CHECK (amount_paisa > 0 AND state IN (\'due\', \'sent\', \'done\') AND (state = \'done\') = (done_at IS NOT NULL) AND reason IN ('.self::REASONS.", 'dispute'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_refunds DROP CONSTRAINT IF EXISTS payment_refunds_check');
            DB::statement("UPDATE payment_refunds SET state = 'due' WHERE state = 'sent'");

            if (DB::table('payment_refunds')->where('reason', 'dispute')->doesntExist()) {
                DB::statement('ALTER TABLE payment_refunds ADD CONSTRAINT payment_refunds_check CHECK (amount_paisa > 0 AND state IN (\'due\', \'done\') AND (state = \'done\') = (done_at IS NOT NULL) AND reason IN ('.self::REASONS.'))');
            }

            DB::statement('ALTER TABLE payment_gateways DROP CONSTRAINT IF EXISTS payment_gateways_settle_check');
            DB::statement('ALTER TABLE online_payments DROP CONSTRAINT IF EXISTS online_payments_purpose_check');

            if (DB::table('online_payments')->whereNull('shop_order_id')->doesntExist()) {
                DB::statement('ALTER TABLE online_payments ALTER COLUMN shop_order_id SET NOT NULL');
            }
        }

        Schema::table('payment_refunds', fn (Blueprint $table) => $table->dropColumn(['via', 'tries', 'asked_at', 'checked_at', 'gateway_ref', 'problem']));
        Schema::table('payment_gateways', fn (Blueprint $table) => $table->dropColumn(['fees_enabled', 'refunds_by_api', 'refunds_auto', 'settle_mode', 'legal_no', 'legal_on']));
        Schema::table('online_payments', function (Blueprint $table) {
            $table->dropIndex(['purpose', 'about_id']);
            $table->dropConstrainedForeignId('business_id');
            $table->dropColumn(['purpose', 'about_id']);
        });
    }
};
