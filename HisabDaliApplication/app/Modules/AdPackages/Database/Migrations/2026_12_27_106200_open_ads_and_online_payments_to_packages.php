<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M80.12 An ad knows whose package its place came from (such an ad takes no
 * free place) and until when it stands as TOP by a package; a paid TOP keeps
 * its own top_until. An online payment can be for a package. Added by hand
 * (batch 22).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ads', function (Blueprint $table) {
            $table->foreignUuid('package_order_id')->nullable()->constrained('ad_package_orders')->nullOnDelete();
            $table->timestamp('package_top_until')->nullable();
            // The ads of a business, for its package and its page.
            $table->index(['business_id', 'state', 'listed_at'], 'ads_of_business');
        });

        $this->purposes("'order', 'invoice', 'sms', 'ai_credit', 'ad', 'ad_package'");
    }

    public function down(): void
    {
        // With money of packages in the table the longer list stays: the rows are papers of money.
        if (DB::table('online_payments')->where('purpose', 'ad_package')->doesntExist()) {
            $this->purposes("'order', 'invoice', 'sms', 'ai_credit', 'ad'");
        }

        Schema::table('ads', function (Blueprint $table) {
            $table->dropIndex('ads_of_business');
            $table->dropConstrainedForeignId('package_order_id');
            $table->dropColumn('package_top_until');
        });
    }

    private function purposes(string $list): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE online_payments DROP CONSTRAINT IF EXISTS online_payments_purpose_check');
            DB::statement("ALTER TABLE online_payments ADD CONSTRAINT online_payments_purpose_check CHECK (purpose IN ({$list}) AND (purpose = 'order') = (shop_order_id IS NOT NULL) AND (purpose = 'order') = (about_id IS NULL))");
        }
    }
};
