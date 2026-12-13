<?php

use App\Support\Sync\ClientId;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M13.12 The universal voucher: every money document of a business is one
 * row here (SRS R1 Part 1 "vouchers", Part 4b M13.12). Model
 * App\Models\Voucher. Written only by App\Modules\Vouchers\Support\Vouchers
 * (FR-M13.12-01): create, reverse; a posted voucher is never edited.
 *
 * Differences from the SRS table, decided for this build:
 *  - Money is whole paisa in bigint columns ending in _paisa
 *    (subtotal_paisa, discount_paisa, total_paisa, paid_paisa, due_paisa).
 *  - due_paisa is a STORED generated column (total − paid) on PostgreSQL;
 *    on other drivers (tests on SQLite) a plain column the service fills.
 *  - counterpart_business_id and pair_id (M13.09 inter-business) are here
 *    from the start.
 *  - No activity_id, ai_request_id or device_id yet (M41.02, M36.02, M25).
 *  - document_sequences is not built: SRV0 numbers are taken under a row
 *    lock on the business (App\Modules\Vouchers\Support\VoucherNumbers).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vouchers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            // sale, purchase, expense, account_transfer, owner_money ... (Vouchers::type)
            $table->string('voucher_type', 30);
            // PREFIX-YY-DEVICE-NNNN, unique per business (FR-M13.12-06).
            $table->string('number', 30);
            $table->date('voucher_date');
            // posted, reversed
            $table->string('status', 12)->default('posted');
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->restrictOnDelete();
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->restrictOnDelete();
            $table->foreignUuid('asset_id')->nullable()->constrained('assets')->restrictOnDelete();
            // The original of a return, a payment's bill, or the voucher a correction replaced.
            $table->uuid('ref_voucher_id')->nullable();
            $table->bigInteger('subtotal_paisa')->default(0);
            $table->bigInteger('discount_paisa')->default(0);
            $table->bigInteger('total_paisa');
            $table->bigInteger('paid_paisa')->default(0);
            $table->uuid('journal_entry_id')->nullable();
            $table->string('reversal_reason', 250)->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignUuid('reversed_by')->nullable()->constrained('users')->restrictOnDelete();
            // app, web, ai, system
            $table->string('origin', 10)->default('web');
            // M13.09: the owner's other business, and the id both vouchers of a pair share.
            $table->foreignUuid('counterpart_business_id')->nullable()->constrained('businesses')->restrictOnDelete();
            $table->uuid('pair_id')->nullable();
            $table->jsonb('flags')->default('[]');
            $table->jsonb('meta')->default('{}');
            $table->string('notes', 500)->nullable();
            ClientId::addColumns($table);
            $table->foreignUuid('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'number']);
            $table->index(['business_id', 'voucher_date']);
            $table->index(['business_id', 'voucher_type', 'voucher_date']);
            $table->index(['business_id', 'party_id']);
            $table->index(['business_id', 'ref_voucher_id']);
            $table->index('pair_id');
        });

        Schema::table('vouchers', function (Blueprint $table) {
            $table->foreign('ref_voucher_id')->references('id')->on('vouchers')->restrictOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('ledger_entries')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE vouchers ADD COLUMN due_paisa bigint GENERATED ALWAYS AS (total_paisa - paid_paisa) STORED');
            DB::statement("ALTER TABLE vouchers ADD CONSTRAINT vouchers_status_check CHECK (status IN ('posted', 'reversed'))");
            DB::statement("ALTER TABLE vouchers ADD CONSTRAINT vouchers_origin_check CHECK (origin IN ('app', 'web', 'ai', 'system'))");
            DB::statement('ALTER TABLE vouchers ADD CONSTRAINT vouchers_discount_check CHECK (discount_paisa >= 0 AND discount_paisa <= subtotal_paisa)');
            DB::statement('ALTER TABLE vouchers ADD CONSTRAINT vouchers_total_check CHECK (total_paisa = subtotal_paisa - discount_paisa)');
            DB::statement('ALTER TABLE vouchers ADD CONSTRAINT vouchers_paid_check CHECK (paid_paisa >= 0 AND paid_paisa <= total_paisa)');
            DB::statement('ALTER TABLE vouchers ADD CONSTRAINT vouchers_pair_check CHECK ((pair_id IS NULL) = (counterpart_business_id IS NULL))');
        } else {
            Schema::table('vouchers', function (Blueprint $table) {
                $table->bigInteger('due_paisa')->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('vouchers');
    }
};
