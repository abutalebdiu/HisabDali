<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M66.03 Orders of schools (batch 39). The order itself is an ordinary sales
 * order (quotations, M12.07) with its goods, prices, advances and bills; here
 * is only what a school adds: when it is needed and which line is for which
 * class. What was delivered, billed, paid and is owed is never kept here.
 * Written by hand: an order is a process, not a form.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignUuid('quotation_id')->unique()->constrained('quotations')->cascadeOnDelete();
            $table->date('needed_by')->nullable();
            // The school year the goods are for.
            $table->smallInteger('year');
            $table->foreignUuid('discount_by')->nullable()->constrained('users')->nullOnDelete();
            // The rest is not wanted any more: it leaves the lists of work.
            $table->date('ended_on')->nullable();
            $table->string('ended_word', 200)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'needed_by']);
            $table->index(['school_id', 'year']);
        });

        Schema::create('school_order_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('school_order_id')->constrained('school_orders')->cascadeOnDelete();
            $table->foreignUuid('quotation_line_id')->unique()->constrained('quotation_lines')->cascadeOnDelete();
            $table->foreignUuid('book_list_id')->nullable()->constrained('book_lists')->nullOnDelete();
            $table->string('class_key', 20)->nullable();
            $table->string('section', 60)->nullable();
            // Only how many, never who.
            $table->unsignedInteger('pupils')->nullable();
            $table->index('school_order_id');
        });

        // Which press of "deliver" or "bill" made which papers: a form sent twice does it once.
        Schema::create('school_order_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('school_order_id')->constrained('school_orders')->cascadeOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('challan_id')->nullable()->constrained('challans')->nullOnDelete();
            $table->foreignUuid('voucher_id')->nullable()->constrained('vouchers')->nullOnDelete();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index('school_order_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE school_order_lines ADD CONSTRAINT school_order_lines_class_check CHECK (class_key IS NULL OR class_key IN ('child', 'c1', 'c2', 'c3', 'c4', 'c5', 'c6', 'c7', 'c8', 'c9', 'c10', 'c11', 'c12', 'admission', 'job', 'other'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('school_order_moves');
        Schema::dropIfExists('school_order_lines');
        Schema::dropIfExists('school_orders');
    }
};
