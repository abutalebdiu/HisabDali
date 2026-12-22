<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M32.06, M32.11, M32.13. Written by hand.
 *
 *  - business_subscriptions.grace_starts_on: the first unpaid day, so more
 *    time from the admin does not move the start of the next bill;
 *    lost_days: days the business was limited before the admin gave more
 *    time, given back when it pays;
 *  - platform_invoice_lines.term_months: how many months were taken at once
 *    (1, or 6 and 12 with their discount); discounts: what the discount on
 *    the line is made of; the line kind "module" (M32.11).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_subscriptions', function (Blueprint $table) {
            $table->date('grace_starts_on')->nullable()->after('paid_until');
            $table->smallInteger('lost_days')->default(0)->after('grace_ends_on');
        });

        Schema::table('platform_invoice_lines', function (Blueprint $table) {
            $table->smallInteger('term_months')->default(1)->after('period_end');
            $table->json('discounts')->nullable()->after('discount_paisa');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE platform_invoice_lines DROP CONSTRAINT IF EXISTS platform_invoice_lines_kind_check');
            DB::statement("ALTER TABLE platform_invoice_lines ADD CONSTRAINT platform_invoice_lines_kind_check CHECK (kind IN ('plan', 'module', 'meter'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE platform_invoice_lines DROP CONSTRAINT IF EXISTS platform_invoice_lines_kind_check');
            // NOT VALID: lines of modules already on paid invoices stay as they are.
            DB::statement("ALTER TABLE platform_invoice_lines ADD CONSTRAINT platform_invoice_lines_kind_check CHECK (kind IN ('plan', 'meter')) NOT VALID");
        }

        Schema::table('platform_invoice_lines', fn (Blueprint $table) => $table->dropColumn(['term_months', 'discounts']));
        Schema::table('business_subscriptions', fn (Blueprint $table) => $table->dropColumn(['grace_starts_on', 'lost_days']));
    }
};
