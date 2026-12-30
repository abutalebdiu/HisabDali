<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M82.04 The market of the morning of a restaurant. A market is one press on
 * one form; the money and the goods stand on ordinary vouchers (a purchase
 * for what goes into the stock, an expense for small things that do not), and
 * a rest_markets row ties the two. No sum is kept here: it is read from the
 * vouchers. rest_buy_rows: the list to take to the market. Added by hand
 * (batch 46).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rest_markets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            // Whom it was bought from and who went, as they are called; a seller who is owed is the party of the vouchers.
            $table->string('seller', 100)->nullable();
            $table->string('bought_by', 60)->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignUuid('purchase_id')->nullable()->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('expense_id')->nullable()->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'day']);
        });

        Schema::create('rest_buy_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->cascadeOnDelete();
            // A raw material of the stock, or only words.
            $table->foreignUuid('item_id')->nullable()->constrained('items')->nullOnDelete();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->string('words', 80);
            // "৫ কেজি", as it is said.
            $table->string('qty', 40)->nullable();
            $table->timestampTz('bought_at')->nullable();
            $table->foreignUuid('bought_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['business_id', 'sort']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE rest_markets ADD CONSTRAINT rest_markets_check CHECK (purchase_id IS NOT NULL OR expense_id IS NOT NULL)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('rest_buy_rows');
        Schema::dropIfExists('rest_markets');
    }
};
