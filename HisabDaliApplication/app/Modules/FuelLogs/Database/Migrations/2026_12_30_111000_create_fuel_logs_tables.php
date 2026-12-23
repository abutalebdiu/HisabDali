<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M40.02 Each time a vehicle was filled (or charged), and what is known of
 * its tanks. A fill never holds money of its own: its cost is in one
 * voucher, made with it (voucher_own) or written before by another page and
 * named here (voucher_line_id). Written only by
 * App\Modules\FuelLogs\Support\Fills and Tanks. Added by hand (batch 25).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fuel_tanks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets')->cascadeOnDelete();
            // diesel, petrol (octane goes in the same tank), cng, lpg, electric.
            $table->string('tank', 8);
            // How much goes in, and how many km one litre (m³, unit) should give. Empty = not known.
            $table->decimal('size', 8, 1)->nullable();
            $table->decimal('expected', 7, 2)->nullable();
            $table->foreignUuid('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['asset_id', 'tank']);
            $table->index('business_id');
        });

        Schema::create('fuel_fills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('asset_id')->constrained('assets');
            // The same form sent twice is one fill.
            $table->uuid('form_key');
            // The day in Dhaka, and the moment (UTC).
            $table->date('filled_on');
            $table->timestamp('filled_at');
            $table->string('kind', 8);
            $table->string('tank', 8);
            $table->decimal('qty', 10, 3);
            // Of one litre, m³ or unit; 0 = not known (only when the driver paid it himself).
            $table->bigInteger('rate_paisa');
            $table->bigInteger('amount_paisa');
            $table->boolean('is_full');
            // A fill before this one was not written down, so no distance can be told up to this one.
            $table->boolean('missed_before')->default(false);
            $table->boolean('meter_broken')->default(false);
            $table->decimal('value', 12, 1)->nullable();
            // Row of AssetCare: marked there, never deleted. No foreign key, so that its table can go without this one.
            $table->uuid('asset_reading_id')->nullable();
            $table->foreignUuid('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            // The trip or the rental it was for.
            $table->foreignUuid('operation_id')->nullable()->constrained('operations')->nullOnDelete();
            $table->string('paid_by', 8);
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            // Made with this fill, and taken back with it.
            $table->boolean('voucher_own')->default(false);
            // Nothing but this fuel is in the voucher, so its whole cost is fuel.
            $table->boolean('voucher_whole')->default(false);
            // The line of an expense written before.
            $table->foreignUuid('voucher_line_id')->nullable()->constrained('voucher_lines')->nullOnDelete();
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->foreignUuid('stock_location_id')->nullable()->constrained('stock_locations')->nullOnDelete();
            // The pump: one of the parties, or only its name; the key is the name without spaces and signs.
            $table->foreignUuid('party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('pump_name', 100)->nullable();
            $table->string('pump_key', 100)->nullable();
            $table->string('note', 500)->nullable();
            $table->foreignUuid('document_id')->nullable()->constrained('documents')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Somebody looked at what seemed unusual; and it was told in a notice.
            $table->timestamp('checked_at')->nullable();
            $table->foreignUuid('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('told_at')->nullable();
            $table->timestamp('undone_at')->nullable();
            $table->foreignUuid('undone_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('undo_reason', 250)->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'filled_on']);
            $table->index(['asset_id', 'filled_at']);
            $table->index('voucher_id');
            $table->index('voucher_line_id');
            $table->index('operation_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE fuel_tanks ADD CONSTRAINT fuel_tanks_check CHECK (tank IN ('diesel', 'petrol', 'cng', 'lpg', 'electric') AND (size IS NULL OR size > 0) AND (expected IS NULL OR expected > 0))");
            DB::statement("ALTER TABLE fuel_fills ADD CONSTRAINT fuel_fills_check CHECK (kind IN ('diesel', 'petrol', 'octane', 'cng', 'lpg', 'electric') AND tank IN ('diesel', 'petrol', 'cng', 'lpg', 'electric') AND paid_by IN ('now', 'credit', 'road', 'driver', 'stock', 'written') AND qty > 0 AND rate_paisa >= 0 AND amount_paisa >= 0)");
            // A voucher made with a fill belongs to that one alone.
            DB::statement('CREATE UNIQUE INDEX fuel_fills_own_voucher ON fuel_fills (voucher_id) WHERE voucher_own');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fuel_fills');
        Schema::dropIfExists('fuel_tanks');
    }
};
