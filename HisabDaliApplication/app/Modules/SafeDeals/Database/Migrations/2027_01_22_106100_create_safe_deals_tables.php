<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.18 Safe deals between two people about an ad (batch 48): the deal with
 * its days, every step, a disagreement and how it ended, pictures, where the
 * seller wants the money, and the money itself: kept by the licensed company
 * (safe_deal_holds), sent to the seller by it (safe_deal_payouts). HisabDali
 * keeps nothing. payment_holds and seller_payouts belong to businesses and
 * stay as they are.
 */
return new class extends Migration
{
    private const TAKING = "'agreed', 'paid', 'sent', 'looking', 'trouble', 'returning'";

    public function up(): void
    {
        Schema::create('safe_deals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('number', 30)->unique();
            $table->uuid('form_key');
            // Empty when the ad was deleted; its number and title stay in the papers of the money.
            $table->foreignUuid('ad_id')->nullable()->constrained('ads')->nullOnDelete();
            $table->string('ad_number', 30);
            $table->string('ad_title', 200);
            $table->foreignUuid('ad_chat_id')->nullable()->constrained('ad_chats')->nullOnDelete();
            $table->foreignUuid('ad_offer_id')->nullable()->constrained('ad_offers')->nullOnDelete();
            $table->foreignUuid('buyer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('seller_id')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('price_paisa');
            // The fee of HisabDali as it was said to both before the yes.
            $table->unsignedInteger('fee_bp')->default(0);
            $table->string('fee_by', 6)->nullable();
            $table->bigInteger('fee_paisa')->default(0);
            // What the buyer pays online.
            $table->bigInteger('pay_paisa');
            $table->string('buyer_words', 500)->nullable();
            // person: handed over with the buyer's code; courier: sent by the seller.
            $table->string('way', 8)->nullable();
            $table->string('way_words', 500)->nullable();
            $table->string('state', 10)->default('asked');
            $table->string('end_reason', 12)->nullable();
            $table->text('code')->nullable();
            $table->unsignedSmallInteger('code_tries')->default(0);
            $table->string('courier_name', 120)->nullable();
            $table->string('courier_no', 80)->nullable();
            $table->timestamp('answer_by');
            $table->timestamp('agreed_at')->nullable();
            $table->timestamp('pay_by')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('hand_by')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('got_at')->nullable();
            $table->timestamp('look_until')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamp('return_by')->nullable();
            $table->timestamp('ended_at')->nullable();
            // Told to the admins once that it stands still.
            $table->timestamp('stuck_at')->nullable();
            $table->timestamps();

            $table->unique(['buyer_id', 'form_key']);
            $table->index(['seller_id', 'created_at']);
            $table->index(['state', 'updated_at']);
            $table->index('ad_id');
        });

        Schema::create('safe_deal_steps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('safe_deal_id')->constrained('safe_deals')->cascadeOnDelete();
            $table->unsignedSmallInteger('no');
            $table->string('what', 24);
            $table->string('side', 8);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('paisa')->nullable();
            $table->timestamp('created_at');

            $table->unique(['safe_deal_id', 'no']);
        });

        Schema::create('safe_deal_troubles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('safe_deal_id')->constrained('safe_deals')->cascadeOnDelete();
            $table->string('side', 8);
            $table->string('reason', 12);
            $table->string('words', 1000)->nullable();
            $table->string('other_words', 1000)->nullable();
            $table->timestamp('other_at')->nullable();
            // What one of the two offers and the other can take.
            $table->string('offer_side', 8)->nullable();
            $table->bigInteger('offer_paisa')->nullable();
            $table->boolean('offer_goods')->default(false);
            // open, decided (one appeal is possible), appealed, final.
            $table->string('state', 8)->default('open');
            $table->string('settled_by', 8)->nullable();
            $table->bigInteger('back_paisa')->nullable();
            $table->boolean('goods_back')->default(false);
            $table->string('decision_words', 1000)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('appeal_until')->nullable();
            $table->string('appeal_side', 8)->nullable();
            $table->string('appeal_words', 1000)->nullable();
            $table->timestamp('appealed_at')->nullable();
            $table->string('final_words', 1000)->nullable();
            $table->foreignUuid('final_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('final_at')->nullable();
            $table->timestamps();

            $table->index(['state', 'appeal_until']);
        });

        Schema::create('safe_deal_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('safe_deal_id')->constrained('safe_deals')->cascadeOnDelete();
            $table->foreignUuid('safe_deal_trouble_id')->nullable()->constrained('safe_deal_troubles')->cascadeOnDelete();
            $table->string('side', 8);
            $table->string('path', 200);
            $table->timestamp('created_at');

            $table->index('safe_deal_id');
        });

        Schema::create('safe_deal_accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 8);
            $table->string('holder_name', 120);
            $table->text('number');
            $table->string('last4', 4);
            $table->string('bank_name', 120)->nullable();
            $table->string('branch_name', 120)->nullable();
            $table->string('routing_no', 9)->nullable();
            $table->timestamp('usable_from');
            $table->timestamp('replaced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('safe_deal_holds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('safe_deal_id')->unique()->constrained('safe_deals')->restrictOnDelete();
            $table->foreignUuid('online_payment_id')->unique()->constrained('online_payments')->restrictOnDelete();
            $table->string('state', 10)->default('held');
            // amount = refund (back to the buyer) + fee (of HisabDali) + released (sent to the seller) once it is over.
            $table->bigInteger('amount_paisa');
            $table->bigInteger('refund_paisa')->default(0);
            $table->bigInteger('fee_paisa')->default(0);
            $table->bigInteger('released_paisa')->default(0);
            // From when the money may go to the seller.
            $table->timestamp('release_from')->nullable();
            $table->timestamp('released_at')->nullable();
            $table->date('sent_on')->nullable();
            $table->timestamps();

            $table->index(['state', 'release_from']);
        });

        Schema::create('safe_deal_payouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('safe_deal_id')->unique()->constrained('safe_deals')->restrictOnDelete();
            $table->foreignUuid('safe_deal_account_id')->nullable()->constrained('safe_deal_accounts')->restrictOnDelete();
            $table->string('state', 8)->default('due');
            $table->bigInteger('net_paisa');
            $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->date('sent_on')->nullable();
            $table->string('reference', 100)->nullable();
            $table->timestamps();

            $table->index(['state', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE safe_deals ADD CONSTRAINT safe_deals_state_check CHECK (state IN ('asked', ".self::TAKING.", 'done', 'off') AND (state IN ('done', 'off')) = (ended_at IS NOT NULL) AND (state = 'off') = (end_reason IS NOT NULL) AND (state IN ('asked', 'off') OR way IS NOT NULL) AND (way IS NULL OR way IN ('person', 'courier')) AND buyer_id <> seller_id)");
            DB::statement("ALTER TABLE safe_deals ADD CONSTRAINT safe_deals_figures_check CHECK (price_paisa > 0 AND fee_paisa >= 0 AND fee_paisa < price_paisa AND (fee_paisa = 0 OR fee_by IN ('buyer', 'seller')) AND pay_paisa = price_paisa + CASE WHEN fee_by = 'buyer' THEN fee_paisa ELSE 0 END)");
            // One deal takes an ad at a time, and one person asks once at a time.
            DB::statement('CREATE UNIQUE INDEX safe_deals_one_ad ON safe_deals (ad_id) WHERE state IN ('.self::TAKING.')');
            DB::statement("CREATE UNIQUE INDEX safe_deals_one_ask ON safe_deals (ad_id, buyer_id) WHERE state NOT IN ('done', 'off')");
            DB::statement("ALTER TABLE safe_deal_steps ADD CONSTRAINT safe_deal_steps_side_check CHECK (side IN ('buyer', 'seller', 'admin', 'system'))");
            DB::statement("ALTER TABLE safe_deal_troubles ADD CONSTRAINT safe_deal_troubles_state_check CHECK (side IN ('buyer', 'seller', 'admin') AND state IN ('open', 'decided', 'appealed', 'final') AND (state = 'open') = (settled_by IS NULL) AND (state = 'open') = (back_paisa IS NULL) AND (state = 'final') = (final_at IS NOT NULL) AND (back_paisa IS NULL OR back_paisa >= 0) AND (offer_side IS NULL) = (offer_paisa IS NULL) AND (settled_by IS NULL OR settled_by IN ('agreed', 'decision', 'appeal')))");
            DB::statement("CREATE UNIQUE INDEX safe_deal_troubles_one_open ON safe_deal_troubles (safe_deal_id) WHERE state <> 'final'");
            DB::statement('CREATE UNIQUE INDEX safe_deal_accounts_one ON safe_deal_accounts (user_id) WHERE replaced_at IS NULL');
            DB::statement("ALTER TABLE safe_deal_accounts ADD CONSTRAINT safe_deal_accounts_kind_check CHECK (kind IN ('bank', 'bkash', 'nagad', 'rocket') AND (kind = 'bank') = (bank_name IS NOT NULL))");
            DB::statement("ALTER TABLE safe_deal_holds ADD CONSTRAINT safe_deal_holds_check CHECK (state IN ('held', 'released', 'closed') AND amount_paisa > 0 AND refund_paisa >= 0 AND fee_paisa >= 0 AND released_paisa >= 0 AND (state = 'released') = (released_at IS NOT NULL)
                AND CASE state WHEN 'held' THEN refund_paisa + fee_paisa <= amount_paisa AND released_paisa = 0 WHEN 'released' THEN refund_paisa + fee_paisa + released_paisa = amount_paisa ELSE refund_paisa = amount_paisa END)");
            DB::statement("ALTER TABLE safe_deal_payouts ADD CONSTRAINT safe_deal_payouts_check CHECK (state IN ('due', 'approved', 'sent') AND net_paisa > 0 AND (state = 'due') = (approved_at IS NULL) AND (state = 'sent') = (sent_at IS NOT NULL) AND (state = 'due' OR safe_deal_account_id IS NOT NULL) AND (state <> 'sent' OR reference IS NOT NULL))");
        }
    }

    public function down(): void
    {
        foreach (['safe_deal_payouts', 'safe_deal_holds', 'safe_deal_accounts', 'safe_deal_photos', 'safe_deal_troubles', 'safe_deal_steps', 'safe_deals'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
