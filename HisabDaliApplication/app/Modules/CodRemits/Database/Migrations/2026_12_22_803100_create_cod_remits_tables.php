<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M18.07 Money of orders paid at the door that a courier, a man of the
 * seller's or an agent hands over. cod_remits is one handing over: who, when,
 * into which account and how much came after their charge; cod_remit_lines is
 * what was expected and what came for each order, and why it was less.
 * Nothing is in the books while it is a draft. Added by hand (batch 16).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cod_remits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            // CR-26-000001, one series for all of HisabDali.
            $table->string('number', 20)->unique();
            $table->string('state', 10)->default('draft');
            // The same two as on the order: the kind, and the name as it was typed first (none = only the kind is known).
            $table->string('carrier_kind', 10);
            $table->string('holder_name', 100)->nullable();
            $table->date('remitted_on');
            $table->string('reference', 60)->nullable();
            $table->foreignUuid('account_id')->constrained('accounts')->restrictOnDelete();
            // Headings of the carrier's charge and of money over what was expected.
            $table->foreignUuid('charge_category_id')->nullable()->constrained('accounts')->restrictOnDelete();
            $table->foreignUuid('extra_category_id')->nullable()->constrained('accounts')->restrictOnDelete();
            // A charge for no order of it, such as for goods that came back.
            $table->bigInteger('other_charge_paisa')->default(0);
            // What really came into the account, typed by the person: it must agree with the lines.
            $table->bigInteger('came_paisa')->default(0);
            $table->string('note', 500)->nullable();
            // Rows of the courier's file that fit no order, with the reason.
            $table->jsonb('left_out')->nullable();
            $table->foreignUuid('charge_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('extra_voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignUuid('taken_back_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('taken_back_at')->nullable();
            $table->string('taken_back_why', 300)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'state', 'remitted_on']);
        });

        Schema::create('cod_remit_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('cod_remit_id')->constrained('cod_remits')->cascadeOnDelete();
            $table->foreignUuid('seller_order_id')->constrained('seller_orders')->cascadeOnDelete();
            $table->bigInteger('expected_paisa');
            $table->bigInteger('handed_paisa')->default(0);
            $table->bigInteger('charge_paisa')->default(0);
            // Why less came: short, not_given or disputed.
            $table->string('reason', 10)->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cod_remit_id', 'seller_order_id']);
            $table->index('seller_order_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE cod_remits ADD CONSTRAINT cod_remits_state_check CHECK (state IN ('draft', 'confirmed', 'taken_back') AND carrier_kind IN ('own', 'courier', 'other', 'agent') AND (state = 'draft') = (confirmed_at IS NULL) AND (state = 'taken_back') = (taken_back_at IS NOT NULL))");
            DB::statement('ALTER TABLE cod_remits ADD CONSTRAINT cod_remits_money_check CHECK (other_charge_paisa >= 0 AND came_paisa >= 0)');
            DB::statement("ALTER TABLE cod_remit_lines ADD CONSTRAINT cod_remit_lines_check CHECK (expected_paisa >= 0 AND handed_paisa >= 0 AND charge_paisa >= 0 AND (reason IS NULL OR reason IN ('short', 'not_given', 'disputed')))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cod_remit_lines');
        Schema::dropIfExists('cod_remits');
    }
};
