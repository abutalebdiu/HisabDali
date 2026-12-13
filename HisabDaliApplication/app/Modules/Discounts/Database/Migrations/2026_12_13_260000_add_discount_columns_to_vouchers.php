<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M12.05 Discount (SRS R1 Part 7 §7.3 "tables"): what the person typed,
 * kept in its own columns so reports need not read jsonb.
 *
 *  - vouchers.discount_type / discount_value: the bill discount as typed
 *    (amount in taka or percent, 2 decimals). The money stays in
 *    vouchers.discount_paisa (= discount_total, the engine's column).
 *  - voucher_lines.discount_type / discount_value: a line's own discount as
 *    typed; line_discount_paisa: that line's own discount in paisa (SRS
 *    `line_discount`). voucher_lines.discount_paisa keeps the line's own
 *    discount plus its share of the bill discount, as the engine posts it.
 *
 * Added by hand. Filled by App\Modules\Discounts\Support\DiscountColumns
 * after a sale is saved; older sales are filled here from the meta the
 * sale form already wrote (meta.bill_discount, meta.discount_input,
 * meta.line_discount_paisa).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vouchers', function (Blueprint $table) {
            $table->string('discount_type', 8)->nullable();
            $table->decimal('discount_value', 16, 2)->nullable();
        });

        Schema::table('voucher_lines', function (Blueprint $table) {
            $table->string('discount_type', 8)->nullable();
            $table->decimal('discount_value', 16, 2)->nullable();
            $table->bigInteger('line_discount_paisa')->default(0);
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach (['vouchers', 'voucher_lines'] as $t) {
                DB::statement("ALTER TABLE {$t} ADD CONSTRAINT {$t}_discount_type_check CHECK (discount_type IS NULL OR discount_type IN ('amount', 'percent'))");
                DB::statement("ALTER TABLE {$t} ADD CONSTRAINT {$t}_discount_value_check CHECK (discount_value IS NULL OR (discount_value >= 0 AND (discount_type <> 'percent' OR discount_value <= 100)))");
            }
            DB::statement('ALTER TABLE voucher_lines ADD CONSTRAINT voucher_lines_line_discount_check CHECK (line_discount_paisa >= 0 AND line_discount_paisa <= discount_paisa)');

            // Older sales: from the meta the sale form wrote.
            $num = "'^[0-9]+(\\.[0-9]{1,2})?$'";
            DB::statement("UPDATE vouchers SET discount_type = meta->'bill_discount'->>'type', discount_value = (meta->'bill_discount'->>'value')::numeric
                WHERE voucher_type = 'sale' AND meta->'bill_discount' IS NOT NULL AND meta->'bill_discount'->>'type' IN ('amount', 'percent')
                AND (meta->'bill_discount'->>'value') ~ {$num}");
            DB::statement("UPDATE voucher_lines SET discount_type = meta->'discount_input'->>'type', discount_value = (meta->'discount_input'->>'value')::numeric
                WHERE meta->'discount_input' IS NOT NULL AND meta->'discount_input'->>'type' IN ('amount', 'percent')
                AND (meta->'discount_input'->>'value') ~ {$num}");
            DB::statement("UPDATE voucher_lines SET line_discount_paisa = LEAST((meta->>'line_discount_paisa')::bigint, discount_paisa)
                WHERE meta->'line_discount_paisa' IS NOT NULL AND (meta->>'line_discount_paisa') ~ '^[0-9]+$'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE voucher_lines DROP CONSTRAINT IF EXISTS voucher_lines_line_discount_check');
            foreach (['vouchers', 'voucher_lines'] as $t) {
                DB::statement("ALTER TABLE {$t} DROP CONSTRAINT IF EXISTS {$t}_discount_type_check");
                DB::statement("ALTER TABLE {$t} DROP CONSTRAINT IF EXISTS {$t}_discount_value_check");
            }
        }

        Schema::table('voucher_lines', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_value', 'line_discount_paisa']);
        });

        Schema::table('vouchers', function (Blueprint $table) {
            $table->dropColumn(['discount_type', 'discount_value']);
        });
    }
};
