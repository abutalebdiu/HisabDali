<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M82.05 The bills of a restaurant (batch 46). The money is an ordinary sale;
 * here stands only which order and table it belongs to, who served, which
 * plates are in it, and what of the sum is food and what service charge. A
 * bill falls with its sale.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rest_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('order_id')->nullable()->constrained('rest_orders')->nullOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('waiter_id')->nullable()->constrained('rest_waiters')->nullOnDelete();
            $table->date('day');
            // As they stood when the bill was made.
            $table->string('order_kind', 8);
            $table->string('table_name', 60)->nullable();
            $table->unsignedInteger('token')->nullable();
            // Which bill of the order this is (1 unless the order is split).
            $table->unsignedSmallInteger('part')->default(1);
            // Food before the discount, the discount (of food only), service charge, VAT; what the guest pays stands on the sale.
            $table->bigInteger('food_paisa');
            $table->bigInteger('less_paisa')->default(0);
            $table->bigInteger('service_paisa')->default(0);
            $table->bigInteger('vat_paisa')->default(0);
            $table->boolean('vat_inside')->default(false);
            // The rule of the service charge this bill was made with: the next bill of the same order keeps it.
            $table->string('service_kind', 8)->default('none');
            $table->bigInteger('service_figure')->default(0);
            $table->boolean('stands')->default(true);
            $table->timestampTz('undone_at')->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day', 'stands']);
            $table->index(['order_id', 'stands']);
            $table->index('waiter_id');
        });
        DB::statement("ALTER TABLE rest_bills ADD CONSTRAINT rest_bills_sums CHECK (food_paisa >= 0 AND less_paisa BETWEEN 0 AND food_paisa AND service_paisa >= 0 AND vat_paisa >= 0 AND part >= 1 AND service_kind IN ('none','fixed','percent'))");

        Schema::create('rest_bill_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('bill_id')->constrained('rest_bills')->cascadeOnDelete();
            $table->foreignUuid('order_line_id')->nullable()->constrained('rest_order_lines')->nullOnDelete();
            $table->unsignedInteger('qty');
            $table->timestamps();
            $table->unique(['bill_id', 'order_line_id']);
            $table->index('order_line_id');
        });
        DB::statement('ALTER TABLE rest_bill_lines ADD CONSTRAINT rest_bill_lines_qty CHECK (qty > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_bill_lines');
        Schema::dropIfExists('rest_bills');
    }
};
