<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.18 (batch 48): an ad says that a safe deal has taken it, a step of a
 * deal is a line in the talk about the ad, and a line of a payment company's
 * statement can be the money it sent to the seller of a deal.
 */
return new class extends Migration
{
    private const WHAT = ['text', 'offer', 'offer_yes', 'offer_no', 'offer_other', 'offer_agreed', 'offer_back'];

    private const MORE = ['deal_asked', 'deal_yes', 'deal_paid', 'deal_handed', 'deal_trouble', 'deal_done', 'deal_off'];

    public function up(): void
    {
        Schema::table('ads', fn (Blueprint $table) => $table->timestamp('reserved_at')->nullable());
        Schema::table('gateway_statement_lines', fn (Blueprint $table) => $table->foreignUuid('safe_deal_payout_id')->nullable()->constrained('safe_deal_payouts')->restrictOnDelete());
        $this->what([...self::WHAT, ...self::MORE]);
    }

    public function down(): void
    {
        DB::table('ad_chat_messages')->whereIn('what', self::MORE)->delete();
        $this->what(self::WHAT);
        Schema::table('gateway_statement_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('safe_deal_payout_id'));
        Schema::table('ads', fn (Blueprint $table) => $table->dropColumn('reserved_at'));
    }

    /** @param list<string> $list */
    private function what(array $list): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE ad_chat_messages DROP CONSTRAINT IF EXISTS ad_chat_messages_what_check');
            DB::statement("ALTER TABLE ad_chat_messages ADD CONSTRAINT ad_chat_messages_what_check CHECK (what IN ('".implode("', '", $list)."') AND (what = 'text') = (paisa IS NULL))");
        }
    }
};
