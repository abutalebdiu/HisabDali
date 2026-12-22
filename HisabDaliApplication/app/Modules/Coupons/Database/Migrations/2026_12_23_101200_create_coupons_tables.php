<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M21.01 Coupons. A coupon without a business is HisabDali's own, and
 * HisabDali pays for it (seller_ledger_entries kinds coupon, coupon_back). A
 * coupon is only less to pay: it has no balance and is never paid out.
 * coupon_uses is one row for each seller's order that used one; an order
 * called off gives its use back. Added by hand (batch 18).
 */
return new class extends Migration
{
    private const KINDS = "'commission', 'vat', 'tax', 'commission_back', 'vat_back', 'tax_back', 'payment', 'adjustment', 'withheld', 'offset'";

    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->nullable()->constrained('businesses')->restrictOnDelete();
            // Capital letters and digits.
            $table->string('code', 20);
            $table->string('name', 100);
            $table->string('kind', 10);
            $table->integer('percent_bp')->nullable();
            // Paisa off the goods of one order.
            $table->bigInteger('off_paisa')->nullable();
            // At most so much with a percent.
            $table->bigInteger('max_off_paisa')->nullable();
            $table->bigInteger('min_items_paisa')->default(0);
            $table->string('scope', 10)->default('all');
            $table->foreignUuid('category_id')->nullable()->constrained('product_categories')->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->integer('max_uses')->nullable();
            $table->integer('per_buyer')->default(1);
            $table->boolean('first_order')->default(false);
            // Shown on the shop's pages; else only who has the code knows it.
            $table->boolean('is_public')->default(false);
            // HisabDali's own: most it may cost in all.
            $table->bigInteger('budget_paisa')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->string('stopped_side', 10)->nullable();
            $table->string('stop_reason', 300)->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('code');
            $table->index(['business_id', 'ends_on']);
        });

        Schema::create('coupon_listings', function (Blueprint $table) {
            $table->foreignUuid('coupon_id')->constrained('coupons')->cascadeOnDelete();
            $table->foreignUuid('online_listing_id')->constrained('online_listings')->cascadeOnDelete();

            $table->primary(['coupon_id', 'online_listing_id']);
            $table->index('online_listing_id');
        });

        Schema::create('coupon_uses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('coupon_id')->constrained('coupons')->restrictOnDelete();
            // The seller of the order.
            $table->foreignUuid('business_id')->constrained('businesses')->restrictOnDelete();
            $table->foreignUuid('seller_order_id')->unique()->constrained('seller_orders')->restrictOnDelete();
            $table->foreignUuid('shop_order_id')->nullable()->constrained('shop_orders')->nullOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('mobile', 20)->nullable();
            $table->string('paid_by', 10);
            // kept: the order is under way; given: the buyer has the goods; back: called off, the use is free again.
            $table->string('state', 10)->default('kept');
            // As ordered, as sold, and of that what came back.
            $table->bigInteger('off_paisa');
            $table->bigInteger('given_paisa')->default(0);
            $table->bigInteger('back_paisa')->default(0);
            $table->timestamps();

            $table->index(['coupon_id', 'state']);
            $table->index(['business_id', 'created_at']);
            $table->index('user_id');
            $table->index('mobile');
        });

        Schema::table('seller_orders', function (Blueprint $table) {
            $table->foreignUuid('coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->string('coupon_code', 20)->nullable();
            $table->index('coupon_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_check CHECK (code ~ '^[A-Z0-9]{4,20}$' AND ends_on >= starts_on AND min_items_paisa >= 0 AND per_buyer > 0 AND (max_uses IS NULL OR max_uses > 0) AND ((kind = 'percent' AND percent_bp BETWEEN 1 AND 9999 AND off_paisa IS NULL) OR (kind = 'amount' AND off_paisa > 0 AND percent_bp IS NULL AND max_off_paisa IS NULL)))");
            DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_owner_check CHECK (scope IN ('all', 'listings') AND (business_id IS NOT NULL OR (scope = 'all' AND budget_paisa > 0)) AND (business_id IS NULL OR budget_paisa IS NULL))");
            DB::statement("ALTER TABLE coupons ADD CONSTRAINT coupons_stop_check CHECK ((stopped_at IS NULL) = (stopped_side IS NULL) AND (stopped_side IS NULL OR stopped_side IN ('seller', 'admin')))");
            DB::statement("ALTER TABLE coupon_uses ADD CONSTRAINT coupon_uses_check CHECK (paid_by IN ('seller', 'platform') AND state IN ('kept', 'given', 'back') AND off_paisa > 0 AND given_paisa >= 0 AND back_paisa BETWEEN 0 AND given_paisa)");
            // One code of a shop, and one of HisabDali, may only be there once.
            DB::statement('CREATE UNIQUE INDEX coupons_code_of_seller ON coupons (business_id, code) WHERE business_id IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX coupons_code_of_platform ON coupons (code) WHERE business_id IS NULL');
            $this->ledger(self::KINDS.", 'coupon', 'coupon_back'", "'commission', 'vat', 'tax', 'coupon_back'");
        }
    }

    public function down(): void
    {
        // Entries are final, so with some of the new kinds there the old checks cannot come back.
        if (DB::getDriverName() === 'pgsql' && DB::table('seller_ledger_entries')->whereIn('kind', ['coupon', 'coupon_back'])->doesntExist()) {
            $this->ledger(self::KINDS, "'commission', 'vat', 'tax'");
        }

        Schema::table('seller_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn('coupon_code');
        });

        foreach (['coupon_uses', 'coupon_listings', 'coupons'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function ledger(string $kinds, string $plus): void
    {
        DB::statement('ALTER TABLE seller_ledger_entries DROP CONSTRAINT IF EXISTS seller_ledger_entries_kind_check');
        DB::statement("ALTER TABLE seller_ledger_entries ADD CONSTRAINT seller_ledger_entries_kind_check CHECK (kind IN ($kinds))");
        DB::statement('ALTER TABLE seller_ledger_entries DROP CONSTRAINT IF EXISTS seller_ledger_entries_sign_check');
        DB::statement("ALTER TABLE seller_ledger_entries ADD CONSTRAINT seller_ledger_entries_sign_check CHECK (CASE WHEN kind IN ($plus) THEN amount_paisa > 0 WHEN kind = 'adjustment' THEN amount_paisa <> 0 ELSE amount_paisa < 0 END)");
    }
};
