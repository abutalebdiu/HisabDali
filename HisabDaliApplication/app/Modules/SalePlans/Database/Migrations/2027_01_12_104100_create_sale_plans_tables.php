<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M63.05 Selling by instalments (batch 38): a plan hangs on one ordinary sale
 * and says on which days what is left of it is to be paid. What was paid is
 * read from the collections set against the sale, never kept here. Customer
 * and guarantor are parties: no mobile here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sale_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('voucher_id')->unique()->constrained('vouchers')->cascadeOnDelete();
            $table->foreignUuid('party_id')->constrained('parties');
            $table->foreignUuid('guarantor_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('freq', 10)->default('monthly'); // weekly, monthly
            $table->unsignedSmallInteger('remind_days')->default(1);
            // Collected against the sale before there was a plan; not a part of its rows.
            $table->bigInteger('before_paisa')->default(0);
            $table->string('state', 10)->default('active'); // active, done, ended
            $table->string('note', 500)->nullable();
            $table->uuid('form_key');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'form_key']);
            $table->index(['business_id', 'state']);
            $table->index('party_id');
            $table->index('guarantor_id');
        });

        Schema::create('sale_plan_rows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('sale_plans')->cascadeOnDelete();
            $table->unsignedSmallInteger('no');
            $table->date('due_on');
            $table->bigInteger('amount_paisa');
            $table->timestamps();
            $table->unique(['plan_id', 'no']);
            $table->index(['business_id', 'due_on']);
        });

        Schema::create('sale_plan_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignUuid('plan_id')->constrained('sale_plans')->cascadeOnDelete();
            $table->string('kind', 10); // person, goods (something came back), ended
            $table->string('word', 200)->nullable();
            // The rows as they were: [[due_on, paisa], ...].
            $table->jsonb('rows_before')->default('[]');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['plan_id', 'created_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE sale_plans ADD CONSTRAINT sale_plans_state_check CHECK (state IN ('active', 'done', 'ended'))");
            DB::statement('ALTER TABLE sale_plan_rows ADD CONSTRAINT sale_plan_rows_amount_check CHECK (amount_paisa > 0)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_plan_changes');
        Schema::dropIfExists('sale_plan_rows');
        Schema::dropIfExists('sale_plans');
    }
};
