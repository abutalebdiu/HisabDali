<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M20.02 Disputes: the buyer and the seller of one part of an online order
 * do not agree and HisabDali decides. disputes is one of them with what is
 * wanted, what was decided and what came of it; dispute_messages is what
 * everybody wrote and did (only added to), dispute_photos are private files.
 * order_returns learns that HisabDali decided it (the seller cannot refuse
 * it before send_by), and seller_ledger_entries which dispute took a part of
 * the commission off. Added by hand (batch 16).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disputes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // DS-26-000001, one series for all of HisabDali.
            $table->string('number', 20)->unique();
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignUuid('seller_order_id')->constrained('seller_orders')->restrictOnDelete();
            // What it starts from: a return that was refused or not answered or finished in time, or a complaint.
            $table->string('source', 20);
            $table->foreignUuid('order_return_id')->nullable()->constrained('order_returns')->restrictOnDelete();
            $table->foreignUuid('complaint_id')->nullable()->constrained('complaints')->restrictOnDelete();
            // The buyer's account, if they have one; else the order's own browser (OrderAccess).
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('opened_side', 10);
            $table->string('wants', 10);
            $table->bigInteger('wants_paisa')->nullable();
            // Goods to send back when there is no return yet: order line id => thousandths of its unit.
            $table->jsonb('lines')->nullable();
            $table->string('state', 10)->default('seller');
            $table->timestamp('opened_at');
            $table->timestamp('answer_by');
            $table->timestamp('decide_by')->nullable();
            $table->timestamp('told_late_at')->nullable();
            // The decision that counts now; the first one is kept beside it after an appeal.
            $table->string('decision', 10)->nullable();
            $table->bigInteger('decision_paisa')->default(0);
            $table->string('decision_note', 1000)->nullable();
            $table->string('decided_side', 10)->nullable();
            $table->foreignUuid('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('way_back_by', 10)->nullable();
            $table->timestamp('appeal_by')->nullable();
            $table->string('appeal_side', 10)->nullable();
            $table->timestamp('appealed_at')->nullable();
            $table->string('first_decision', 10)->nullable();
            $table->bigInteger('first_paisa')->nullable();
            $table->string('first_note', 1000)->nullable();
            $table->foreignUuid('first_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('buyer_agreed_at')->nullable();
            $table->timestamp('seller_agreed_at')->nullable();
            // What came of it: the sum given back and out of what (hold = the provider had it, seller = from the seller's own money).
            $table->timestamp('final_at')->nullable();
            $table->string('money_by', 10)->nullable();
            $table->bigInteger('given_paisa')->default(0);
            $table->timestamp('pay_by')->nullable();
            $table->timestamp('late_at')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('paid_how', 10)->nullable();
            $table->string('paid_ref', 60)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('confirm_by')->nullable();
            $table->timestamp('not_come_at')->nullable();
            // The expense in the seller's books.
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->string('closed_how', 20)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'state', 'opened_at']);
            $table->index(['state', 'decide_by']);
            $table->index('seller_order_id');
            $table->index('user_id');
            $table->unique(['order_return_id', 'source']);
            $table->unique('complaint_id');
        });

        Schema::create('dispute_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('dispute_id')->constrained('disputes')->cascadeOnDelete();
            $table->unsignedInteger('message_no');
            $table->string('side', 10);
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 20);
            $table->text('body')->nullable();
            $table->timestamp('created_at');

            $table->unique(['dispute_id', 'message_no']);
        });

        Schema::create('dispute_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('dispute_id')->constrained('disputes')->cascadeOnDelete();
            $table->foreignUuid('dispute_message_id')->constrained('dispute_messages')->cascadeOnDelete();
            $table->string('path', 200);
            $table->timestamp('created_at');

            $table->index('dispute_message_id');
        });

        Schema::table('order_returns', function (Blueprint $table) {
            $table->foreignUuid('dispute_id')->nullable()->constrained('disputes')->nullOnDelete();
            $table->string('way_back_by', 10)->nullable();
            // Until then the seller cannot refuse it; after it they may say that nothing came.
            $table->timestamp('send_by')->nullable();
        });

        // No foreign key: ON DELETE SET NULL would be an update, which the ledger's trigger refuses; a dispute is never deleted.
        // There already when this was rolled back with entries of disputes in the ledger (see down).
        if (! Schema::hasColumn('seller_ledger_entries', 'dispute_id')) {
            Schema::table('seller_ledger_entries', fn (Blueprint $table) => $table->uuid('dispute_id')->nullable());
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE disputes ADD CONSTRAINT disputes_state_check CHECK (state IN ('seller', 'support', 'decided', 'appeal', 'paying', 'paid', 'check', 'done', 'withdrawn') AND (state IN ('done', 'withdrawn')) = (closed_at IS NOT NULL))");
            DB::statement("ALTER TABLE disputes ADD CONSTRAINT disputes_kinds_check CHECK (source IN ('return_refused', 'return_late', 'complaint') AND opened_side IN ('buyer', 'support') AND wants IN ('return', 'part', 'all') AND (decision IS NULL OR decision IN ('return', 'part', 'all', 'nothing')) AND (money_by IS NULL OR money_by IN ('hold', 'seller')) AND (way_back_by IS NULL OR way_back_by IN ('buyer', 'seller')) AND (appeal_side IS NULL OR appeal_side IN ('buyer', 'seller')))");
            DB::statement("ALTER TABLE disputes ADD CONSTRAINT disputes_money_check CHECK (given_paisa >= 0 AND decision_paisa >= 0 AND (wants_paisa IS NULL OR wants_paisa > 0) AND (state NOT IN ('paying', 'paid', 'check') OR (money_by = 'seller' AND given_paisa > 0)))");
            DB::statement("ALTER TABLE disputes ADD CONSTRAINT disputes_source_check CHECK ((source = 'complaint') = (order_return_id IS NULL) AND (source = 'complaint') = (complaint_id IS NOT NULL))");
            DB::statement("ALTER TABLE dispute_messages ADD CONSTRAINT dispute_messages_side_check CHECK (side IN ('buyer', 'seller', 'support', 'system'))");
            // One at a time about an order, also when a page is sent twice at once.
            DB::statement("CREATE UNIQUE INDEX disputes_open_unique ON disputes (seller_order_id) WHERE state NOT IN ('done', 'withdrawn')");
            // The commission of an order may be lowered once by each dispute.
            DB::statement('DROP INDEX IF EXISTS seller_ledger_entries_once_order');
            DB::statement('CREATE UNIQUE INDEX seller_ledger_entries_once_order ON seller_ledger_entries (seller_order_id, kind) WHERE order_return_id IS NULL AND dispute_id IS NULL AND seller_order_id IS NOT NULL');
            DB::statement('DROP INDEX IF EXISTS seller_ledger_entries_once_dispute');
            DB::statement('CREATE UNIQUE INDEX seller_ledger_entries_once_dispute ON seller_ledger_entries (dispute_id, kind) WHERE dispute_id IS NOT NULL');
        }
    }

    public function down(): void
    {
        // Entries are final and more than one dispute may have lowered an order's commission: then the
        // column stays, with its indexes, so that each entry can still be told apart.
        if (! DB::table('seller_ledger_entries')->whereNotNull('dispute_id')->exists()) {
            if (DB::getDriverName() === 'pgsql') {
                DB::statement('DROP INDEX IF EXISTS seller_ledger_entries_once_dispute');
                DB::statement('DROP INDEX IF EXISTS seller_ledger_entries_once_order');
                DB::statement('CREATE UNIQUE INDEX seller_ledger_entries_once_order ON seller_ledger_entries (seller_order_id, kind) WHERE order_return_id IS NULL AND seller_order_id IS NOT NULL');
            }

            Schema::table('seller_ledger_entries', fn (Blueprint $table) => $table->dropColumn('dispute_id'));
        }

        Schema::table('order_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dispute_id');
            $table->dropColumn(['way_back_by', 'send_by']);
        });
        Schema::dropIfExists('dispute_photos');
        Schema::dropIfExists('dispute_messages');
        Schema::dropIfExists('disputes');
    }
};
