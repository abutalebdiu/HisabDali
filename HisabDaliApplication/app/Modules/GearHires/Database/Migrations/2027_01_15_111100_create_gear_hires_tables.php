<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M68.05 Things lent for rent (batch 41): an operation gear_hire with the same
 * id, the things with their price as it stood that day, and each time some of
 * them came back. The customer is always a party: no mobile here; the place is
 * encrypted. Money is read from the vouchers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gear_hires', function (Blueprint $table) {
            // The same as operation_id.
            $table->uuid('id')->primary();
            $table->foreignUuid('operation_id')->unique()->constrained('operations')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // promised, out, back, cancelled = the operation planned, active, completed, cancelled.
            $table->string('state', 10)->default('promised');
            $table->foreignUuid('party_id')->constrained('parties');
            // Days in Dhaka: as promised, and the day it really went.
            $table->date('out_on');
            $table->date('back_on');
            $table->date('gone_on')->nullable();
            // Days that are charged for things that cost by the day.
            $table->unsignedSmallInteger('days')->default(1);
            $table->text('place')->nullable();
            $table->string('carry_words', 120)->nullable();
            $table->bigInteger('carry_paisa')->default(0);
            // Before VAT: rent and carrying, discount; then what days late and broken things cost on top.
            $table->bigInteger('goods_paisa')->default(0);
            $table->string('discount_type', 10)->default('amount');
            $table->decimal('discount_value', 14, 2)->nullable();
            $table->bigInteger('discount_paisa')->default(0);
            $table->foreignUuid('discount_by')->nullable()->constrained('users')->nullOnDelete();
            $table->bigInteger('late_paisa')->default(0);
            $table->bigInteger('damage_paisa')->default(0);
            $table->bigInteger('total_paisa')->default(0);
            $table->bigInteger('deposit_asked_paisa')->default(0);
            // Why more was promised than is free.
            $table->string('short_words', 200)->nullable();
            // The bill: a sale; null while there is none, or when there was nothing to pay.
            $table->foreignUuid('voucher_id')->nullable()->unique()->constrained('vouchers')->nullOnDelete();
            $table->date('billed_on')->nullable();
            $table->string('note', 500)->nullable();
            $table->string('cancel_reason', 200)->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state', 'out_on']);
            $table->index(['business_id', 'state', 'back_on']);
            $table->index(['party_id', 'out_on']);
        });

        Schema::create('gear_hire_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('hire_id')->constrained('gear_hires')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('gear_id')->constrained('event_gears');
            $table->unsignedSmallInteger('position')->default(0);
            // As they stood that day.
            $table->string('name', 80);
            $table->string('unit', 10);
            $table->string('rent_by', 10)->default('day'); // day, hire
            $table->bigInteger('list_paisa')->nullable();
            $table->bigInteger('rate_paisa')->default(0);
            $table->bigInteger('worth_paisa')->nullable();
            // Promised, and what really went (null = not out yet).
            $table->unsignedInteger('qty');
            $table->unsignedInteger('out_qty')->nullable();
            // Sums of gear_hire_backs.
            $table->unsignedInteger('whole')->default(0);
            $table->unsignedInteger('broken')->default(0);
            $table->unsignedInteger('missing')->default(0);
            // Rent; and what the customer pays for broken and missing ones (null = not said yet).
            $table->bigInteger('paisa')->default(0);
            $table->bigInteger('damage_paisa')->nullable();
            $table->timestamps();
            $table->unique(['hire_id', 'gear_id']);
            $table->index('gear_id');
        });

        Schema::create('gear_hire_backs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('hire_id')->constrained('gear_hires')->cascadeOnDelete();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->date('day');
            // line id => [whole, broken, missing]
            $table->jsonb('counts');
            $table->string('words', 200)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('undone_at')->nullable();
            $table->timestamps();
            $table->unique(['hire_id', 'form_key']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE gear_hires ADD CONSTRAINT gear_hires_check CHECK (state IN ('promised', 'out', 'back', 'cancelled') AND id = operation_id AND back_on >= out_on AND discount_type IN ('amount', 'percent') AND goods_paisa >= discount_paisa AND discount_paisa >= 0 AND carry_paisa >= 0 AND late_paisa >= 0 AND damage_paisa >= 0 AND deposit_asked_paisa >= 0 AND total_paisa = goods_paisa - discount_paisa + late_paisa + damage_paisa)");
            DB::statement("ALTER TABLE gear_hire_lines ADD CONSTRAINT gear_hire_lines_check CHECK (rent_by IN ('day', 'hire') AND qty > 0 AND rate_paisa >= 0 AND paisa >= 0 AND whole + broken + missing <= COALESCE(out_qty, 0) AND (damage_paisa IS NULL OR damage_paisa >= 0))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gear_hire_backs');
        Schema::dropIfExists('gear_hire_lines');
        Schema::dropIfExists('gear_hires');
    }
};
