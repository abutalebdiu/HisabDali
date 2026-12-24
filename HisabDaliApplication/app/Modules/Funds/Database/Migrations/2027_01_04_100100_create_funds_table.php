<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M48.05 Funds of a mosque that are kept apart (building, zakat, orphans).
 * The general fund has no row: it is whatever names no fund. The fund is a
 * dimension of the ledger (Plan 01, part ঙ২), so every line of a voucher
 * carries it. Written by App\Modules\Funds\Support only. Added by hand
 * (batch 30).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('funds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('business_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            // building, zakat, orphan, other
            $table->string('kind', 12);
            // Money may not be moved out of it to another fund.
            $table->boolean('closed')->default(false);
            $table->bigInteger('target_paisa')->nullable();
            $table->string('note', 500)->nullable();
            $table->smallInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->uuid('form_key')->nullable();
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['business_id', 'name']);
            $table->unique(['business_id', 'form_key']);
        });

        Schema::table('vouchers', function (Blueprint $table) {
            $table->foreignUuid('fund_id')->nullable()->constrained('funds')->restrictOnDelete();
        });

        Schema::table('ledger_lines', function (Blueprint $table) {
            $table->foreignUuid('fund_id')->nullable()->constrained('funds')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE funds ADD CONSTRAINT funds_kind_check CHECK (kind IN ('building', 'zakat', 'orphan', 'other'))");
            DB::statement('ALTER TABLE funds ADD CONSTRAINT funds_target_check CHECK (target_paisa IS NULL OR target_paisa > 0)');
            DB::statement('CREATE INDEX ledger_lines_fund_index ON ledger_lines (business_id, fund_id) WHERE fund_id IS NOT NULL');
            DB::statement('CREATE INDEX vouchers_fund_index ON vouchers (business_id, fund_id) WHERE fund_id IS NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::table('ledger_lines', fn (Blueprint $table) => $table->dropConstrainedForeignId('fund_id'));
        Schema::table('vouchers', fn (Blueprint $table) => $table->dropConstrainedForeignId('fund_id'));
        Schema::dropIfExists('funds');
    }
};
